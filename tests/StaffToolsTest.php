<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * What staff see (v1.10.0): the server's sign-in button (ADMIN-SSO-01), Resync Status
 * (RESYNC-01), ordered limits (ORDER-ZERO-01), warnings of a new domain
 * (CREATE-WARN-01) and the service tab (ADMIN-TAB-01).
 *
 * @covers \PanelDnsResellerService
 * @covers \PanelDnsResellerHooks
 * @covers \PanelDnsResellerDriftSync
 */
final class StaffToolsTest extends TestCase
{
    private FakeApi $api;
    private string $whmcsStatus = 'Active';

    protected function setUp(): void
    {
        Capsule::reset();
        \WHMCS\Cache\Store::clear();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__activity_log'] = $GLOBALS['__local_api'] = [];
        $this->api = new FakeApi();
        PanelDnsResellerService::$apiFactory = fn () => $this->api;
        PanelDnsResellerDriftSync::$apiFactory = fn () => $this->api;
        Capsule::$handler = function (FakeQuery $q, string $op) {
            if ($q->baseTable() === 'tblhosting' && $op === 'first' && $q->hasWhere('tblhosting.id', '=', 500)) {
                return (object) ['service_id' => 500, 'domainstatus' => $this->whmcsStatus, 'paneldns_id' => '42', 'server_id' => 1, 'notes' => '', 'servertype' => 'paneldnsreseller'];
            }
            if ($q->baseTable() === 'tblservers' && $op === 'first') return (object) ['id' => 1, 'hostname' => 'paneldns.test', 'secure' => 1, 'accesshash' => 'k'];
            return null;
        };
    }

    protected function tearDown(): void
    {
        PanelDnsResellerService::$apiFactory = PanelDnsResellerDriftSync::$apiFactory = null;
        Capsule::reset();
        \WHMCS\Cache\Store::clear();
    }

    private static function params(array $over = []): array
    {
        return $over + ['serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'model' => (object) ['id' => 500, 'dedicatedip' => '42']];
    }

    // ── ADMIN-SSO-01 ─────────────────────────────────────────────────────────

    /** WHMCS calls it for the server: there is no service and no customer. Up to 1.9.9 it always failed. */
    public function test_the_server_button_opens_the_resellers_own_dashboard(): void
    {
        $r = paneldnsreseller_AdminSingleSignOn(['serverhostname' => 'PanelDNS.test', 'serversecure' => 'on', 'serverport' => '443']);
        $this->assertSame(['success' => true, 'redirectTo' => 'https://paneldns.test/zones'], $r);
        $this->assertSame([], $this->api->calls, 'no sign-in link is made for anybody');
        $this->assertSame('Open PanelDNS', paneldnsreseller_MetaData()['AdminSingleSignOnLabel']);
        $this->assertSame('http://localhost:8080/zones', PanelDnsResellerService::adminSso(['serverhostname' => 'localhost', 'serverport' => 8080])['redirectTo']);
    }

    /** @dataProvider hostProvider */
    public function test_a_hostname_that_is_not_one_is_refused(string $host): void
    {
        $r = PanelDnsResellerService::adminSso(['serverhostname' => $host, 'serversecure' => true]);
        $this->assertFalse($r['success']);
        $this->assertArrayNotHasKey('redirectTo', $r);
    }

    public static function hostProvider(): array
    {
        return [[''], ['evil.test/x'], ['user@evil.test'], ['a b'], ["paneldns.test\r\nX: y"], ['javascript:alert(1)']];
    }

    // ── RESYNC-01 ────────────────────────────────────────────────────────────

    /** @dataProvider resyncProvider */
    public function test_resync_compares_the_status_now(string $whmcs, array $answer, string $says, ?array $patch): void
    {
        $this->whmcsStatus = $whmcs;
        $this->api->on('GET', '/api/v1/sub-clients/42', $answer)
            ->on('PATCH', '/api/v1/sub-clients/42', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 42, 'status' => 'suspended']]));
        $cache = new \WHMCS\Cache\Store();
        $cache->put('paneldns-sub-summary:42', ['old'], 60);

        $out = paneldnsreseller_resyncStatus(self::params());

        $this->assertStringContainsString($says, $out);
        $this->assertCount(1, $this->api->callsTo('GET', '/api/v1/sub-clients/42'), 'PanelDNS is asked');
        $this->assertSame($patch === null ? [] : [$patch], array_column($this->api->callsTo('PATCH', '/api/v1/sub-clients/42'), 'body'));
        $this->assertNull($cache->get('paneldns-sub-summary:42'));
    }

    public static function resyncProvider(): array
    {
        $is = static fn (string $s) => FakeApi::json(200, ['ok' => true, 'data' => ['id' => 42, 'status' => $s]]);
        return [
            'the same'                     => ['Active', $is('active'), 'success', null],
            'suspended in WHMCS only'      => ['Suspended', $is('active'), 'success', ['status' => 'suspended']],
            'unpaid in WHMCS, active there' => ['Pending', $is('active'), 'nothing was changed', null],
            'not there'                    => ['Active', FakeApi::json(404, ['message' => 'Not found.']), 'no sub-client 42', null],
            'token refused'                => ['Active', FakeApi::json(403, ['message' => 'Forbidden']), 'sub_clients:read', null],
        ];
    }

    public function test_resync_before_create_says_what_to_do(): void
    {
        $this->assertStringContainsString('Run Create', paneldnsreseller_resyncStatus(self::params(['model' => (object) ['id' => 500, 'dedicatedip' => '']])));
        $this->assertSame([], $this->api->calls);
    }

    // ── ORDER-ZERO-01 ────────────────────────────────────────────────────────

    /** @dataProvider orderedProvider */
    public function test_only_the_word_unlimited_removes_an_ordered_limit(array $options, int $zones, int $records, array $product = ['5', '100'], array $addons = []): void
    {
        Capsule::$handler = fn (FakeQuery $q, string $op) => $op === 'get' && $q->baseTable() === 'tblhostingaddons' ? $addons : null;
        $this->api->on('PATCH', '/api/v1/sub-clients/42', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 42]]));
        PanelDnsResellerService::run('changePackage', self::params(['configoption1' => $product[0], 'configoption2' => $product[1], 'configoptions' => $options, 'customfields' => ['Zone Limit' => 'unlimited', 'Max Records Per Zone' => 'unlimited']]));
        $body = $this->api->callsTo('PATCH', '/api/v1/sub-clients/42')[0]['body'];
        $this->assertSame([$zones, $records], [$body['zone_limit'], $body['max_records']]);
    }

    public static function orderedProvider(): array
    {
        $both = static fn ($v): array => ['Zone Limit' => $v, 'Max Records Per Zone' => $v]; // the names before 1.10.1
        $pack = [(object) ['id' => 9, 'name' => 'Acme DNS +10 Zones', 'status' => 'Active']];
        return [
            'nothing ordered'          => [[], 5, 100],
            'the new names'            => [['Domain Limit' => '30', 'Max Records Per Domain' => '250'], 30, 250],
            'both names'               => [$both('20') + ['Domain Limit' => '30', 'Max Records Per Domain' => '250'], 30, 250],
            'a number'                 => [$both('20'), 20, 20],
            'a number with a word'     => [$both('25 Zones'), 25, 25],
            'zero'                     => [$both('0'), 5, 100],
            'zero from a quantity'     => [$both(0), 5, 100],
            'less than one'            => [$both('0.5'), 5, 100],
            'negative'                 => [$both('-5'), 5, 100],
            'blank'                    => [$both(''), 5, 100],
            'other text'               => [$both('Lots'), 5, 100],
            'text that contains it'    => [$both('not unlimited'), 5, 100],
            'not a value at all'       => [$both(['unlimited']), 5, 100],
            'unlimited'                => [$both('unlimited'), 0, 0],
            'unlimited, case, spaces'  => [$both(' Unlimited '), 0, 0],
            'unlimited with a label'   => [$both('unlimited|As many as you like'), 0, 0],
            'only a label says it'     => [$both('10|Unlimited'), 10, 10],
            'product without a limit'  => [$both('0'), 0, 0, ['0', '0']],
            'zero and an addon'        => [$both('0'), 15, 100, ['5', '100'], $pack],
            'negative and an addon'    => [$both('-5'), 15, 100, ['5', '100'], $pack],
            'unlimited and an addon'   => [$both('unlimited'), 0, 0, ['5', '100'], $pack],
        ];
    }

    // ── CREATE-WARN-01 ───────────────────────────────────────────────────────

    public function test_warnings_of_a_new_domain_reach_the_activity_log(): void
    {
        $this->api->on('POST', '/api/v1/zones', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'provider_id' => 3], 'warnings' => ['Record www CNAME was refused.', 5, ' ']]));
        $resp = PanelDnsResellerHooks::createZone($this->api, 'example.com', 42, ['service_id' => 500, 'user_id' => 7]);
        $this->assertTrue($resp['ok']);
        $this->assertStringContainsString('example.com (service #500) was added, with a warning: Record www CNAME was refused.', implode("\n", $GLOBALS['__activity_log']));
        $this->assertSame([], PanelDnsResellerHooks::createWarnings(['ok' => true, 'raw_body' => '{"ok":true,"data":{}}']));
        $this->assertSame([], PanelDnsResellerHooks::createWarnings(['ok' => false, 'raw_body' => '{"warnings":["x"]}']));
    }

    // ── ADMIN-TAB-01 ─────────────────────────────────────────────────────────

    private function tab(array $answer, array $params = []): string
    {
        $this->api->on('GET', '/api/v1/sub-clients/42/summary', $answer)
            ->on('GET', '/api/v1/zones', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['total' => 0]]));
        return implode("\n", array_map(static fn ($k, $v) => "{$k}: {$v}", array_keys($f = PanelDnsResellerService::adminServicesTabFields(self::params($params))), $f));
    }

    public function test_the_service_tab_says_how_to_fix_what_is_wrong(): void
    {
        $this->assertStringContainsString('Run Create under Module Commands', $this->tab(FakeApi::json(200, []), ['model' => (object) ['dedicatedip' => '']]));
        foreach ([401, 403] as $code) {
            $this->assertStringContainsString('sub_clients:read', $this->tab(FakeApi::json($code, ['message' => 'x'])), (string) $code);
        }
        $this->assertStringContainsString('no sub-client 42', $this->tab(FakeApi::json(404, ['message' => 'x'])));
    }

    public function test_the_service_tab_has_readable_dates_and_colours(): void
    {
        $tab = $this->tab(FakeApi::json(200, ['ok' => true, 'data' => ['sub_client' => ['id' => 42, 'status' => 'suspended', 'updated_at' => '2026-12-20T09:30:00Z'], 'usage' => ['zones' => 0, 'records' => 0], 'limits' => ['zones' => 5, 'records' => 100]]]));
        $this->assertStringNotContainsString('2026-12-20T', $tab);
        $this->assertStringContainsString('2026', $tab);
        $this->assertStringContainsString('data-s="warn">Suspended</span>', $tab, 'StyleTest checks the contrast of the colours');
        $this->assertDoesNotMatchRegularExpression('/style="[^"]*(?<![-\w])color:/', $tab, 'every colour is in staff.css');
    }

    /** STAFF-CARD-01: names and numbers from PanelDNS are text, and the records have no bar (RECORD-LIMIT-01). */
    public function test_the_service_tab_is_one_card_and_its_values_are_text(): void
    {
        $html = $this->tab(FakeApi::json(200, ['ok' => true, 'data' => ['sub_client' => ['id' => 42, 'status' => '<b>odd', 'email' => '<i>x@example.com'],
            'usage' => ['zones' => 4, 'records' => 200], 'limits' => ['zones' => 5, 'records' => 100]]]), ['serverhostname' => 'x"><b>.example.com']);
        $this->assertStringStartsWith('PanelDNS: <style>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>', $html);
        $card = StaffCard::read($html);
        $this->assertSame(['PanelDNS Sub-client ID 42', '&lt;b&gt;odd', '&lt;i&gt;x@example.com'], [$card['title'], $card['status'], $card['Sub-client Email']]);
        $this->assertSame('4 / 5 80%', strip_tags($card['Domains used / limit']));
        $this->assertSame('200 in total, up to 100 per domain', $card['Records']);
        $this->assertSame(1, substr_count($html, '<progress '));
        $this->assertStringContainsString('value="80" data-s="warn"', $html);
        $this->assertSame('paneldnsreseller v' . PanelDnsResellerModule::VERSION, $card['version']);
    }
}
