<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * NS-EFFECTIVE-01, NS-ZONE-01, DELETE-WARN-01 (v1.9.7).
 *
 * - GET /api/v1/org/nameservers: `nameservers` is the org's configured white-label set,
 *   verified or not; PanelDNS 3.152.0 adds `effective` (what the org's new zones get).
 *   The overview card, the welcome email and the service notes use `effective`, else
 *   `nameservers` on an older server. Product overrides (configoption4-7) still win.
 * - The records page uses the zone's own `nameservers` (ZoneApiResource), else the above.
 * - DELETE /zones/{id} can answer 200 with a `warning`; the client sees it.
 *
 * @covers \PanelDnsResellerService
 * @covers \PanelDnsEmbeddedDnsManager
 * @covers \PanelDnsResellerHooks
 */
final class NameserversEffectiveTest extends TestCase
{
    private const ORG_NS = ['ok' => true, 'data' => [
        'nameservers'      => ['ns1.unverified.test', 'ns2.unverified.test'],
        'verified'         => false,
        'soa_email'        => null,
        'effective'        => ['ns1.platform.test', 'ns2.platform.test'],
        'effective_source' => 'platform',
    ]];

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__local_api'] = [];
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        $GLOBALS['__activity_log'] = [];
        $_SESSION = [];
        $_POST = [];
        $_GET = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__local_api_handler']);
        PanelDnsResellerService::$apiFactory = null;
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        unset($_SERVER['REQUEST_METHOD']);
        $_SESSION = [];
        $_POST = [];
        $_GET = [];
    }

    // ── orgNameservers() ───────────────────────────────────────────────────────

    public function test_effective_is_preferred_over_the_configured_names(): void
    {
        $this->assertSame(['ns1.platform.test', 'ns2.platform.test'], PanelDnsResellerService::orgNameservers(self::ORG_NS['data']));
    }

    public function test_an_older_server_without_effective_falls_back_to_nameservers(): void
    {
        $this->assertSame(['ns1.acme.test'], PanelDnsResellerService::orgNameservers(['nameservers' => ['ns1.acme.test', ' ', '']]));
    }

    public function test_an_empty_effective_list_is_not_replaced_by_unverified_names(): void
    {
        $this->assertSame([], PanelDnsResellerService::orgNameservers(['nameservers' => ['ns1.unverified.test'], 'effective' => []]));
    }

    public function test_garbage_is_empty(): void
    {
        $this->assertSame([], PanelDnsResellerService::orgNameservers(null));
        $this->assertSame([], PanelDnsResellerService::orgNameservers(['effective' => 'ns1.test']));
    }

    public function test_product_overrides_still_win(): void
    {
        $api = (new FakeApi())->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, self::ORG_NS));
        $this->assertSame(['ns1.reseller.test'], PanelDnsResellerService::nameserversFor($api, ['configoption4' => 'ns1.reseller.test']));
        $this->assertSame([], $api->calls);
    }

    // ── Welcome email, service notes, overview card ─────────────────────────────

    private function provisioningApi(): FakeApi
    {
        $api = (new FakeApi())
            ->on('GET', '/api/v1/licence-status', FakeApi::json(200, ['ok' => true, 'data' => [
                'format' => 1, 'sub_status' => 'active', 'modules_unlocked' => ['whmcs-reseller'], 'expires_at' => null,
            ]]))
            ->on('GET', '/api/v1/legal-version', FakeApi::json(200, ['ok' => true, 'version' => '2026-04-01']))
            ->on('GET', '/api/v1/summary', FakeApi::json(200, ['ok' => true, 'data' => [
                'org' => ['id' => 3, 'slug' => 'acme'], 'links' => ['portal' => 'https://paneldns.test/portal/acme'],
            ]]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, self::ORG_NS))
            ->on('POST', '/api/v1/sub-clients', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 77]]))
            ->on('POST', '/api/v1/sub-clients/77/sso-token', FakeApi::json(200, ['ok' => true, 'data' => [
                'login_url' => 'https://paneldns.test/portal/sso/consume?token=x', 'expires_in' => 60,
            ]]));
        PanelDnsResellerService::$apiFactory = fn () => $api;
        return $api;
    }

    private function params(array $over = []): array
    {
        return array_replace_recursive([
            'serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'password' => 'short', 'configoption1' => '5', 'configoption2' => '100', 'configoption3' => 'on',
            'clientsdetails' => ['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'jane@example.com'],
        ], $over);
    }

    public function test_welcome_email_and_service_notes_use_effective(): void
    {
        $this->provisioningApi();
        $this->assertSame('success', PanelDnsResellerService::run('createAccount', $this->params()));

        $vars = array_column($GLOBALS['__local_api'], 1, 0)['SendEmail'] ?? [];
        $this->assertSame("ns1.platform.test\nns2.platform.test", $vars['customvars']['paneldns_nameservers']);

        $notes = array_values(array_filter(
            Capsule::ops('update', 'tblhosting'),
            fn ($q) => is_array($q->arg) && str_contains((string) ($q->arg['notes'] ?? ''), 'PanelDNS Nameservers')
        ));
        $this->assertNotEmpty($notes, 'the nameservers are written to the service notes');
        $this->assertStringContainsString('ns1.platform.test', $notes[0]->arg['notes']);
        $this->assertStringNotContainsString('unverified', $notes[0]->arg['notes']);
    }

    public function test_the_overview_card_uses_effective(): void
    {
        $api = $this->provisioningApi();
        $api->on('GET', '/api/v1/sub-clients/77/summary', FakeApi::json(200, ['ok' => true, 'data' => [
                'sub_client' => ['id' => 77, 'status' => 'active'], 'usage' => ['zones' => 0, 'records' => 0], 'limits' => ['zones' => 5, 'records' => 100],
            ]]))
            ->on('GET', '/api/v1/zones', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 0]]));

        $params = $this->params();
        $params['model'] = (object) ['dedicatedip' => '77'];
        $out = PanelDnsResellerService::clientArea($params);

        $this->assertSame(['ns1.platform.test', 'ns2.platform.test'], $out['vars']['paneldns_nameservers']);
    }

    // ── Records page: the zone's own nameservers ──────────────────────────────

    private function recordsPageApi(array $zone): FakeApi
    {
        return (new FakeApi())
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => $zone + ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]))
            ->on('GET', '/api/v1/zones/9/records', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 500, 'total' => 0]]))
            ->on('GET', '/api/v1/zones/9/dnssec', FakeApi::json(422, ['ok' => false, 'error' => 'Zone has no provider.', 'code' => 422]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, self::ORG_NS));
    }

    public function test_the_records_page_shows_the_zones_own_nameservers(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['zone' => '9'];
        $api = $this->recordsPageApi(['nameservers' => ['ada.ns.cloudflare.test', 'bob.ns.cloudflare.test']]);

        $out = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('records');

        $this->assertSame('templates/client/zone-records', $out['templatefile']);
        $this->assertSame(['ada.ns.cloudflare.test', 'bob.ns.cloudflare.test'], $out['vars']['nameservers']);
        $this->assertSame([], $api->callsTo('GET', '/api/v1/org/nameservers'), 'the zone fetch already has them');
    }

    public function test_a_zone_without_nameservers_falls_back_to_the_org_list(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['zone' => '9'];
        $api = $this->recordsPageApi(['nameservers' => []]);

        $out = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('records');

        $this->assertSame(['ns1.platform.test', 'ns2.platform.test'], $out['vars']['nameservers']);
    }

    // ── Zone delete warning ────────────────────────────────────────────────────

    private function deleteZone(array $deleteBody): array
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SESSION['paneldns_csrf_500'] = 'tok';
        $_POST = ['csrf' => 'tok', 'zone_id' => '9', 'confirm_name' => 'example.com'];
        $api = (new FakeApi())
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]))
            ->on('DELETE', '/api/v1/zones/9', FakeApi::json(200, $deleteBody))
            ->on('GET', '/api/v1/zones', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 0]]));
        return (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('do-zone-delete');
    }

    public function test_a_refused_provider_delete_shows_the_warning(): void
    {
        $out = $this->deleteZone(['ok' => true, 'data' => null,
            'warning' => 'The DNS server refused to delete example.com. PanelDNS deleted it and will retry.']);

        $this->assertSame('warning', $out['vars']['flash']['type']);
        // CLIENT-TEXT-01 (v1.10.0): the warning names DNS servers, so it goes to the staff log.
        $this->assertSame('example.com was removed. It may take until tomorrow to disappear everywhere.', $out['vars']['flash']['msg']);
        $this->assertStringContainsString('refused to delete example.com', implode("\n", $GLOBALS['__activity_log']));
    }

    public function test_a_clean_delete_still_says_deleted(): void
    {
        $out = $this->deleteZone(['ok' => true, 'data' => null]);

        $this->assertSame(['type' => 'success', 'msg' => 'example.com was removed.'], $out['vars']['flash']);
    }

    public function test_response_warning_reads_only_successful_bodies(): void
    {
        $ok = ['ok' => true, 'raw_body' => json_encode(['ok' => true, 'warning' => ' w '])];
        $this->assertSame('w', PanelDnsResellerHooks::responseWarning($ok));
        $this->assertNull(PanelDnsResellerHooks::responseWarning(['ok' => false, 'raw_body' => json_encode(['warning' => 'x'])]));
        $this->assertNull(PanelDnsResellerHooks::responseWarning(['ok' => true, 'raw_body' => 'not json']));
    }
}
