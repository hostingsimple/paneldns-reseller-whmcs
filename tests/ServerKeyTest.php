<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * KEY-READ-01 (v1.10.0): the API token is read from tblservers.accesshash whether WHMCS
 * stores the field encrypted or as plain text, and an unreadable one is reported.
 *
 * Up to 1.9.9 every job without a service (cron, domain and addon hooks) used the
 * decrypt()ed value whatever it was. Where the column is plain text that is rubbish, so
 * PanelDNS refused all of them.
 *
 * @covers \PanelDnsResellerApi
 * @covers \PanelDnsResellerDriftSync
 * @covers \PanelDnsResellerHooks
 * @covers \PanelDnsResellerService
 */
final class ServerKeyTest extends TestCase
{
    private const KEY     = '12|abcDEF0123456789abcDEF0123456789abcDEF01';
    private const RUBBISH = "\x9f\x02\xffq\x00";

    protected function setUp(): void
    {
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__activity_log'] = [];
        $GLOBALS['__module_log']   = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__decrypt']);
        PanelDnsResellerDriftSync::$apiFactory = null;
        Capsule::reset();
    }

    /** @dataProvider storedProvider */
    public function test_the_token_is_found_however_it_is_stored(string $stored, string $decrypted, string $key): void
    {
        $GLOBALS['__decrypt'] = fn (string $s) => $decrypted;
        $this->assertSame($key, PanelDnsResellerApi::serverKey($stored));
    }

    public static function storedProvider(): array
    {
        return [
            'encrypted'                        => ['bG9uZ2NpcGhlcg==', self::KEY, self::KEY],
            'encrypted, with a line end'       => ['bG9uZ2NpcGhlcg==', self::KEY . "\n", self::KEY],
            'plain text, decrypts to rubbish'  => [self::KEY, self::RUBBISH, self::KEY],
            'plain text, decrypts to nothing'  => [self::KEY, '', self::KEY],
            'plain text, decrypts to ASCII'    => [self::KEY, 'x7', self::KEY],
            'both look like a token'           => [self::KEY, '13|other', '13|other'],
            'encrypted, not our token format'  => ['bG9uZw==', 'some-other-token', 'some-other-token'],
            'neither'                          => ['bG9uZw==', self::RUBBISH, ''],
            'empty'                            => ['', '', ''],
        ];
    }

    public function test_a_decrypt_error_falls_back_to_the_stored_token(): void
    {
        $GLOBALS['__decrypt'] = fn (string $s) => throw new \RuntimeException('bad payload');
        $this->assertSame(self::KEY, PanelDnsResellerApi::serverKey(self::KEY));
        $this->assertSame('', PanelDnsResellerApi::serverKey('bG9uZw=='));
    }

    public function test_the_daily_sync_uses_a_token_stored_as_plain_text(): void
    {
        $GLOBALS['__decrypt'] = fn (string $s) => self::RUBBISH;
        $this->assertSame(self::KEY, $this->sync(self::KEY)['key']);
    }

    public function test_the_daily_sync_reports_an_unreadable_token_and_calls_nothing(): void
    {
        $GLOBALS['__decrypt'] = fn (string $s) => self::RUBBISH;

        $r = $this->sync('bG9uZw==');

        $this->assertNull($r['key'], 'no API client is made');
        $log = implode("\n", $GLOBALS['__activity_log']);
        $this->assertStringContainsString('server #1: API key unreadable', $log);
        $this->assertStringNotContainsString('bG9uZw==', $log, 'the stored value is never logged');
        $this->assertSame([], array_filter(Capsule::ops('update', 'tblhosting')));
    }

    private function sync(string $accessHash): array
    {
        $seen = null;
        PanelDnsResellerDriftSync::$apiFactory = function (array $server) use (&$seen) {
            $seen = $server['serveraccesshash'];
            return (new FakeApi())->on('GET', '/api/v1/sub-clients/42', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 42, 'status' => 'active']]));
        };
        Capsule::$handler = fn (FakeQuery $q, string $op) => match (true) {
            $q->baseTable() === 'tblhosting' && $op === 'get' => [(object) [
                'service_id' => 500, 'domainstatus' => 'Active', 'paneldns_id' => '42', 'server_id' => 1, 'notes' => '', 'servertype' => 'paneldnsreseller',
            ]],
            $q->baseTable() === 'tblservers' && $op === 'first' => (object) ['id' => 1, 'hostname' => 'paneldns.test', 'secure' => 1, 'accesshash' => $accessHash],
            default => null,
        };
        PanelDnsResellerDriftSync::run();
        return ['key' => $seen];
    }

    public function test_the_hooks_read_the_token_the_same_way(): void
    {
        $GLOBALS['__decrypt'] = fn (string $s) => self::RUBBISH;
        $make = new \ReflectionMethod(PanelDnsResellerHooks::class, 'apiForServer');
        $row  = (object) ['server_hostname' => '203.0.113.10', 'server_key' => self::KEY, 'server_secure' => 1, 'server_port' => 443];

        $api = $make->invoke(null, $row);
        $this->assertSame(self::KEY, (new \ReflectionProperty(PanelDnsResellerApi::class, 'apiKey'))->getValue($api));

        $row->server_key = 'bG9uZw==';
        try {
            $make->invoke(null, $row);
            $this->fail('an unreadable token must not be used');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('API key unreadable', implode("\n", $GLOBALS['__activity_log']));
        }
    }

    public function test_a_module_command_says_the_token_is_unreadable(): void
    {
        $GLOBALS['__decrypt'] = fn (string $s) => self::RUBBISH;
        $params = ['serviceid' => 500, 'serverhostname' => '203.0.113.10', 'serversecure' => true, 'serveraccesshash' => 'bG9uZw=='];

        $this->assertSame(PanelDnsResellerService::MSG_KEY_UNREADABLE, PanelDnsResellerService::run('suspendAccount', $params));
        $this->assertSame(['success' => false, 'error' => PanelDnsResellerService::MSG_KEY_UNREADABLE], PanelDnsResellerService::testServerConnection($params));
        $this->assertStringNotContainsString('bG9uZw==', (string) json_encode([$GLOBALS['__module_log'], $GLOBALS['__activity_log']]));
    }
}
