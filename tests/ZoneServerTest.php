<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * ZONE-SERVER-01, DEFAULT-RECORDS-01 and ORDER-DOMAIN-01 (v1.10.0): where a new zone goes,
 * what is in it, and the domain that came with the order.
 *
 * Up to 1.9.9 the module never said on which DNS server a zone belongs and reported
 * "created" for a zone on none, which does not answer.
 *
 * @covers \PanelDnsResellerHooks
 * @covers \PanelDnsResellerService
 * @covers \PanelDnsEmbeddedDnsManager
 */
final class ZoneServerTest extends TestCase
{
    private const SUB = 42;
    private FakeApi $api;

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $_SESSION = ['paneldns_csrf_500' => 'tok'];
        $_GET = $_POST = [];
        $GLOBALS['__activity_log'] = [];
        $GLOBALS['__local_api'] = [];
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        Capsule::$handler = fn (FakeQuery $q, string $op) => $q->baseTable() === 'tbldomains' && $op === 'get'
            ? [(object) ['domain' => 'example.com', 'status' => 'Active']] : null;
        $this->api = (new FakeApi())
            ->on('GET', '/api/v1/licence-status', FakeApi::json(200, ['ok' => true, 'data' => [
                'format' => 1, 'sub_status' => 'active', 'modules_unlocked' => ['whmcs-reseller'], 'expires_at' => null,
            ]]))
            ->on('POST', '/api/v1/sub-clients', FakeApi::json(201, ['ok' => true, 'data' => ['id' => self::SUB]]))
            ->on('GET', '/api/v1/zones', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 0]]))
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'sub_client_id' => self::SUB, 'provider_id' => 3]]))
            ->on('GET', '/api/v1/zones/9/records', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 500, 'total' => 0]]))
            ->on('POST', '/api/v1/zones/9/records', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 1]]));
        $this->created(['id' => 9, 'name' => 'example.com', 'provider_id' => 3]);
        $api = $this->api;
        PanelDnsResellerService::$apiFactory = fn () => $api;
    }

    protected function tearDown(): void
    {
        PanelDnsResellerService::$apiFactory = null;
        unset($GLOBALS['__local_api_handler'], $_SERVER['REQUEST_METHOD']);
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        $_SESSION = $_GET = $_POST = [];
    }

    private function created(array $zone, int $status = 201): void
    {
        $this->api->on('POST', '/api/v1/zones', FakeApi::json($status, ['ok' => true, 'data' => $zone]));
    }

    private function add(array $params = []): array
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => 'tok', 'name' => 'example.com'];
        return (new PanelDnsEmbeddedDnsManager($this->api, self::SUB, $params + ['serviceid' => 500, 'userid' => 7]))->handle('do-zone-create');
    }

    private function createBody(): array
    {
        return $this->api->callsTo('POST', '/api/v1/zones')[0]['body'];
    }

    private static function log(): string
    {
        return implode("\n", $GLOBALS['__activity_log']);
    }

    // ── Which DNS server ───────────────────────────────────────────────────────

    public function test_without_a_setting_the_default_server_decides(): void
    {
        $this->add();
        // An explicit null would mean "on no server": the key has to be absent.
        $this->assertArrayNotHasKey('provider_id', $this->createBody());
    }

    public function test_the_products_dns_server_id_is_sent(): void
    {
        $this->add(['configoption14' => ' 12 ']);
        $this->assertSame(12, $this->createBody()['provider_id']);
    }

    public function test_a_setting_that_is_not_a_number_is_reported_and_not_sent(): void
    {
        $this->add(['configoption14' => 'ns1']);
        $this->assertArrayNotHasKey('provider_id', $this->createBody());
        $this->assertStringContainsString('"DNS Server ID" that is not a number', self::log());
    }

    public function test_a_server_the_org_cannot_use_is_explained_to_staff_not_the_customer(): void
    {
        $this->api->on('POST', '/api/v1/zones', FakeApi::json(404, ['ok' => false, 'error' => 'Server not found.', 'code' => 404]));
        $out = $this->add(['configoption14' => '99']);
        $this->assertSame('We cannot add this domain right now. Please contact support.', $out['vars']['flash']['msg']);
        $this->assertStringContainsString('(99) is not a DNS server', self::log());
    }

    public function test_a_zone_on_no_server_is_kept_and_not_called_live(): void
    {
        $this->created(['id' => 9, 'name' => 'example.com', 'provider_id' => null]);

        $out = $this->add(['configoption15' => '@ A 192.0.2.1']);

        $this->assertSame('warning', $out['vars']['flash']['type']);
        $this->assertStringContainsString('saved, but it is not live yet', $out['vars']['flash']['msg']);
        $this->assertStringContainsString('is on no DNS server', self::log(), 'staff are told');
        $this->assertStringContainsString('service #500', self::log());
        $this->assertSame([], array_filter($this->api->calls, fn ($c) => $c['method'] === 'DELETE'), 'the zone is kept');
        $this->assertSame([], $this->api->callsTo('POST', '/api/v1/zones/9/records'));
    }

    public function test_the_list_shows_a_domain_that_is_not_live(): void
    {
        $this->api->on('GET', '/api/v1/zones', FakeApi::json(200, ['ok' => true, 'data' => [
            ['id' => 9, 'name' => 'example.com', 'sub_client_id' => self::SUB, 'status' => 'active', 'provider_id' => null],
        ], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1]]));
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $html = MiniSmarty::page((new PanelDnsEmbeddedDnsManager($this->api, self::SUB, ['serviceid' => 500, 'userid' => 7]))->handle('zones') + []);
        $this->assertStringContainsString('Not live yet', $html);
    }

    /** @dataProvider liveProvider */
    public function test_zone_is_live(bool $live, array $zone): void
    {
        $this->assertSame($live, PanelDnsResellerHooks::zoneIsLive(['data' => $zone]));
    }

    public static function liveProvider(): array
    {
        return [
            'on a server'                      => [true, ['provider_id' => 3]],
            'on none'                          => [false, ['provider_id' => null]],
            'a PanelDNS that does not say'     => [true, ['id' => 9]],
            'a secondary zone has no server'   => [true, ['provider_id' => null, 'kind' => 'secondary']],
        ];
    }

    // ── Records for new domains ────────────────────────────────────────────────

    public function test_the_products_records_are_added_to_a_new_domain(): void
    {
        $this->add(['configoption15' => "@ A 192.0.2.10\nwww CNAME @\n@ MX 10 mail.@\n"]);

        $this->assertSame([
            ['name' => '@', 'type' => 'A', 'content' => '192.0.2.10', 'ttl' => 3600],
            ['name' => 'www', 'type' => 'CNAME', 'content' => 'example.com', 'ttl' => 3600],
            ['name' => '@', 'type' => 'MX', 'content' => 'mail.example.com', 'ttl' => 3600, 'priority' => 10],
        ], array_column($this->api->callsTo('POST', '/api/v1/zones/9/records'), 'body'));
        $this->assertSame([], $GLOBALS['__activity_log']);
    }

    public function test_a_record_that_fails_does_not_undo_the_domain_and_staff_are_told(): void
    {
        $this->api->on('POST', '/api/v1/zones/9/records', FakeApi::json(422, ['ok' => false, 'error' => 'not a valid IPv4 address', 'code' => 422]));
        $out = $this->add(['configoption15' => '@ A 999.0.2.10']);
        $this->assertSame('success', $out['vars']['flash']['type']);
        $this->assertStringContainsString('@ A: not a valid IPv4 address', self::log());
    }

    public function test_a_record_that_is_already_there_is_not_a_problem(): void
    {
        $this->api->on('POST', '/api/v1/zones/9/records', FakeApi::json(422, ['ok' => false, 'error' => 'x', 'reason' => 'duplicate_record']));
        $this->add(['configoption15' => '@ A 192.0.2.10']);
        $this->assertSame([], $GLOBALS['__activity_log']);
    }

    public function test_the_record_list_is_read_line_by_line(): void
    {
        $r = PanelDnsResellerHooks::parseDefaultRecords(
            "# web\r\n@ a 192.0.2.1\r\n\r\n@ TXT \"v=spf1 -all\"\n_sip._tcp SRV 10 5 5060 sip.@\n; x\n"
                . "@ SOA x\nonly-a-name\n@ MX mail.example.com\n@ CAA 0 issue \"letsencrypt.org\"\n",
            'example.com'
        );
        $this->assertSame([
            ['name' => '@', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 3600],
            ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 -all', 'ttl' => 3600],
            ['name' => '_sip._tcp', 'type' => 'SRV', 'content' => '5 5060 sip.example.com', 'ttl' => 3600, 'priority' => 10],
            ['name' => '@', 'type' => 'CAA', 'content' => '0 issue "letsencrypt.org"', 'ttl' => 3600],
        ], $r['records']);
        $this->assertSame([
            'line 7 is not "name type value"', 'line 8 is not "name type value"', 'line 9 needs a priority before the value',
        ], $r['errors']);
    }

    public function test_at_most_twenty_records_are_added(): void
    {
        $r = PanelDnsResellerHooks::parseDefaultRecords(str_repeat("x TXT y\n", 30), 'example.com');
        $this->assertCount(20, $r['records']);
        $this->assertSame(['only the first 20 records are used'], $r['errors']);
    }

    // ── The ordered domain ─────────────────────────────────────────────────────

    /** @dataProvider orderedDomainProvider */
    public function test_the_ordered_domain_is_set_up_only_when_it_is_the_customers(int $creates, array $domains, string $autoZone, string $domain): void
    {
        Capsule::$handler = fn (FakeQuery $q, string $op) => $q->baseTable() === 'tbldomains' && $op === 'get'
            ? array_values(array_filter(
                array_map(fn (array $d) => (object) ['domain' => $d[0], 'status' => $d[1]], $domains),
                fn (object $d) => !is_array($q->whereValue('domain')) || in_array($d->domain, $q->whereValue('domain'), true)
            )) : null;

        $this->assertSame('success', PanelDnsResellerService::run('createAccount', [
            'serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'domain' => $domain, 'configoption1' => '5', 'configoption9' => $autoZone,
            'clientsdetails' => ['firstname' => 'Jane', 'email' => 'jane@example.com'],
        ]));

        $calls = $this->api->callsTo('POST', '/api/v1/zones');
        $this->assertCount($creates, $calls);
        if ($creates > 0) {
            $this->assertSame('example.com', $calls[0]['body']['name']);
            $this->assertSame(self::SUB, $calls[0]['body']['sub_client_id']);
        }
    }

    public static function orderedDomainProvider(): array
    {
        return [
            'registered here'               => [1, [['example.com', 'Active']], 'on', 'Example.com'],
            'typed in, not on the account'  => [0, [], 'on', 'example.com'],
            'transfer not finished'         => [0, [['example.com', 'Pending Transfer']], 'on', 'example.com'],
            'automatic zones are off'       => [0, [['example.com', 'Active']], '', 'example.com'],
            'no domain with the order'      => [0, [['example.com', 'Active']], 'on', ''],
        ];
    }
}
