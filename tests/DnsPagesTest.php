<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * The customer's DNS pages as rendered (v1.10.0): redirect after a change, forms that keep
 * what was typed, limits, locked records, DNSSEC off, approval, and confirmations.
 *
 * @covers \PanelDnsEmbeddedDnsManager
 */
final class DnsPagesTest extends TestCase
{
    private const SUB = 42;
    private FakeApi $api;
    /** @var list<string> */
    private array $redirects = [];
    /** @var list<array> */
    private array $records = [];
    /** @var list<array> */
    private array $zones = [];

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__module_log'] = $GLOBALS['__activity_log'] = [];
        $_SESSION = ['paneldns_csrf_500' => 'tok'];
        $_GET = $_POST = [];
        Capsule::$handler = fn (FakeQuery $q, string $op) => $q->baseTable() === 'tbldomains' && $op === 'get'
            ? array_values(array_filter(
                [(object) ['domain' => 'example.com', 'status' => 'Active'], (object) ['domain' => 'second.com', 'status' => 'Active']],
                fn (object $d) => !is_array($q->whereValue('domain')) || in_array($d->domain, $q->whereValue('domain'), true)
            )) : null;
        $this->zones   = [['id' => 9, 'name' => 'example.com', 'sub_client_id' => self::SUB, 'status' => 'active', 'provider_id' => 3]];
        $this->records = [['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => 300]];
        $this->api = (new FakeApi())
            ->on('GET', '/api/v1/zones', fn () => self::listing($this->zones, 50))
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => $this->zones[0]]))
            ->on('GET', '/api/v1/zones/9/records', fn () => self::listing($this->records, 500))
            ->on('POST', '/api/v1/zones/9/records', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 6]]))
            ->on('PATCH', '/api/v1/zones/9/records/5', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 5]]))
            ->on('DELETE', '/api/v1/zones/9/records/5', FakeApi::json(200, ['ok' => true, 'data' => null]))
            ->on('GET', '/api/v1/zones/9/dnssec', FakeApi::json(200, ['ok' => true, 'data' => ['enabled' => true, 'ds_records' => ['12345 13 2 ABCDEF']]]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['nameservers' => ['ns1.acme.test']]]));
        $this->limits(5, 100);
        PanelDnsEmbeddedDnsManager::$redirect = function (string $url): void { $this->redirects[] = $url; };
    }

    protected function tearDown(): void
    {
        PanelDnsEmbeddedDnsManager::$redirect = null;
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_SEC_FETCH_SITE']);
        $_SESSION = $_GET = $_POST = [];
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
    }

    private static function listing(array $rows, int $perPage): array
    {
        return FakeApi::json(200, ['ok' => true, 'data' => $rows, 'meta' => ['page' => 1, 'per_page' => $perPage, 'total' => count($rows)]]);
    }

    private function limits(int $zones, int $records): void
    {
        $this->api->on('GET', '/api/v1/sub-clients/42/summary', FakeApi::json(200, ['ok' => true, 'data' => [
            'limits' => ['zones' => $zones, 'records' => $records],
        ]]));
    }

    private function get(string $action, array $query = [], array $extra = []): string
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET  = $query;
        $_POST = [];
        return $this->html($action, $extra);
    }

    private function post(string $action, array $post, array $params = []): string
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET  = [];
        $_POST = $post + ['csrf' => 'tok', 'zone_id' => '9'];
        return $this->html($action, [], $params);
    }

    /** The page as WHMCS would print it (white space squeezed). */
    private function html(string $action, array $extra = [], array $params = []): string
    {
        $out = (new PanelDnsEmbeddedDnsManager($this->api, self::SUB, $params + ['serviceid' => 500, 'userid' => 7]))->handle($action);
        $out['vars'] += $extra + ['ui_css' => '', 'ui_js' => ''];
        return (string) preg_replace('/\s+/', ' ', MiniSmarty::page($out));
    }

    private static function dom(string $html): \DOMXPath
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8">' . $html);
        return new \DOMXPath($doc);
    }

    private static function field(string $html, string $name): ?string
    {
        $x = self::dom($html);
        $option = $x->query("//select[@name='{$name}']/option[@selected]")->item(0);
        $input  = $option ?? $x->query("//input[@name='{$name}']")->item(0);
        return $input?->getAttribute('value');
    }

    // ── Redirect after a change (REDIRECT-02) ──────────────────────────────────

    public function test_every_change_ends_in_a_redirect_so_a_refresh_does_not_repeat_it(): void
    {
        $this->api
            ->on('POST', '/api/v1/zones', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 9, 'provider_id' => 3]]))
            ->on('DELETE', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => null]))
            ->on('POST', '/api/v1/zones/9/import', FakeApi::json(200, ['ok' => true, 'data' => null]))
            ->on('POST', '/api/v1/zones/9/dnssec', FakeApi::json(200, ['ok' => true, 'data' => ['enabled' => true]]));
        $records = 'clientarea.php?action=productdetails&id=500&customAction=records&zone=9#dns-manager';
        $list    = 'clientarea.php?action=productdetails&id=500&customAction=zones#dns-manager';

        foreach ([
            ['do-zone-create', ['name' => 'example.com'], $records],
            ['do-record-create', ['type' => 'A', 'name' => 'www', 'content' => '192.0.2.1'], $records],
            ['do-record-update', ['record_id' => '5', 'type' => 'A', 'name' => 'www', 'content' => '192.0.2.1'], $records],
            ['do-record-delete', ['record_id' => '5'], $records],
            ['do-dnssec-toggle', ['enable' => '1'], $records],
            ['do-zone-import', ['zone_file' => 'x', 'replace_ok' => '1'], $records],
            ['do-zone-delete', ['confirm_name' => 'example.com'], $list],
        ] as [$action, $post, $to]) {
            $this->redirects = [];
            $_SESSION['paneldns_csrf_500'] = 'tok';
            $this->post($action, $post);
            $this->assertSame([$to], $this->redirects, $action);
        }
    }

    public function test_a_failure_does_not_redirect(): void
    {
        $this->post('do-record-create', ['type' => 'A', 'name' => 'www', 'content' => '']);
        $this->assertSame([], $this->redirects);
    }

    // ── Forms keep what was typed (FORM-KEEP-01, EDIT-MODE-01) ─────────────────

    public function test_a_refused_new_record_keeps_every_value(): void
    {
        $this->api->on('POST', '/api/v1/zones/9/records', FakeApi::json(422, ['ok' => false, 'error' => "'mail' is not a valid hostname.", 'code' => 422]));

        $html = $this->post('do-record-create', ['type' => 'MX', 'name' => 'shop', 'content' => 'mail', 'ttl' => '900', 'priority' => '20']);

        foreach (['type' => 'MX', 'name' => 'shop', 'content' => 'mail', 'ttl' => '900', 'priority' => '20'] as $name => $value) {
            $this->assertSame($value, self::field($html, $name), $name);
        }
        $this->assertStringContainsString('is not a valid hostname', $html);
        $this->assertStringContainsString('customAction=do-record-create', $html);
    }

    public function test_a_refused_edit_stays_on_the_same_record(): void
    {
        $this->api->on('PATCH', '/api/v1/zones/9/records/5', FakeApi::json(422, ['ok' => false, 'error' => "'x' is not a valid IPv4 address.", 'code' => 422]));

        $html = $this->post('do-record-update', ['record_id' => '5', 'type' => 'A', 'name' => 'www', 'content' => 'x', 'ttl' => '300']);

        // Up to 1.9.9 the form went back to "Add", so sending it again made a second record.
        $this->assertStringContainsString('Edit this record', $html);
        $this->assertStringContainsString('customAction=do-record-update', $html);
        $this->assertStringNotContainsString('customAction=do-record-create', $html);
        $this->assertSame('5', self::field($html, 'record_id'));
        $this->assertSame('x', self::field($html, 'content'));
    }

    public function test_edit_opens_the_record_without_javascript(): void
    {
        $html = $this->get('records', ['zone' => '9', 'edit' => '5']);
        $this->assertSame(['5', 'www', '192.0.2.7', '300'], array_map(fn ($n) => self::field($html, $n), ['record_id', 'name', 'content', 'ttl']));
        $this->assertStringContainsString('That record no longer exists.', $this->get('records', ['zone' => '9', 'edit' => '77']));
    }

    public function test_a_refused_domain_name_is_kept(): void
    {
        $x = self::dom($this->post('do-zone-create', ['name' => 'bad name']));
        $this->assertSame('bad name', $x->query("//input[@id='dnsm-domain']")->item(0)->getAttribute('value'));
    }

    // ── A form that is too old (FORM-EXPIRED-01) ───────────────────────────────

    public function test_an_expired_form_changes_nothing_and_shows_the_page_again(): void
    {
        $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
        $html = $this->post('do-record-create', ['csrf' => 'old', 'type' => 'A', 'name' => 'www', 'content' => '192.0.2.99']);

        $this->assertSame([], $this->api->callsTo('POST', '/api/v1/zones/9/records'));
        $this->assertStringContainsString('This page was open for too long', $html);
        $this->assertSame('192.0.2.99', self::field($html, 'content'));
        $this->assertSame('tok', self::field($html, 'csrf'), 'and it can be sent again');
    }

    /** @dataProvider foreignProvider */
    public function test_a_form_from_another_site_cannot_fill_in_values(?string $site): void
    {
        if ($site !== null) $_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
        $html = $this->post('do-record-create', ['csrf' => 'guess', 'type' => 'A', 'name' => 'www', 'content' => '203.0.113.66']);
        $this->assertStringNotContainsString('203.0.113.66', $html);
        $this->assertSame([], $this->api->callsTo('POST', '/api/v1/zones/9/records'));
    }

    public static function foreignProvider(): array
    {
        return ['another site' => ['cross-site'], 'a sibling' => ['same-site'], 'an old browser' => [null]];
    }

    // ── Limits (ZONE-LIMIT-01, RECORD-LIMIT-01) ────────────────────────────────

    public function test_the_domain_page_counts_its_own_records(): void
    {
        $this->records = array_map(fn (int $i) => ['id' => $i, 'name' => "r{$i}", 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 300], range(1, 11));
        $this->assertStringContainsString('11 of 100 used.', $this->get('records', ['zone' => '9']));
        \WHMCS\Cache\Store::clear();
        $this->limits(0, 0);
        $this->assertStringContainsString('11 in total.', $this->get('records', ['zone' => '9']));
    }

    public function test_a_full_plan_offers_an_upgrade_instead_of_a_form_that_fails(): void
    {
        $this->limits(1, 100);
        $html = $this->get('zones', [], ['packagesupgrade' => true]);
        $this->assertStringContainsString('1 of 1 domains used.', $html);
        $this->assertStringContainsString('upgrade.php?type=package&amp;id=500', $html);
        $this->assertStringNotContainsString('customAction=zone-create', $html);
        $this->assertStringNotContainsString('customAction=do-zone-create', $html);

        $html = $this->get('zone-create');
        $this->assertStringContainsString('all 1 domains', $html);
        $this->assertStringContainsString('Contact us if you need more', $html, 'no upgrade offered by WHMCS');
        $this->assertStringNotContainsString('<form', $html);
    }

    // ── The customer's own domains (OWN-DOMAINS-01) ────────────────────────────

    public function test_the_customers_other_domains_can_be_added_with_a_click(): void
    {
        $x = self::dom($this->get('zones'));
        $forms = $x->query("//form[contains(@action,'customAction=do-zone-create')]");
        $this->assertSame(1, $forms->length, 'example.com is here already');
        $this->assertSame('second.com', $x->query(".//input[@name='name']", $forms->item(0))->item(0)->getAttribute('value'));
        $this->assertSame('tok', $x->query(".//input[@name='csrf']", $forms->item(0))->item(0)->getAttribute('value'));

        $q = Capsule::ops('get', 'tbldomains')[0];
        $this->assertTrue($q->hasWhere('userid', '=', 7));
        $this->assertTrue($q->hasWhere('status', '=', 'Active'));
    }

    public function test_when_whmcs_cannot_list_domains_the_name_can_be_typed(): void
    {
        Capsule::$handler = fn () => throw new \RuntimeException('db');
        $this->assertNotNull(self::field($this->get('zone-create'), 'name'));
    }

    // ── Locked records (RECORD-LOCK-01) ────────────────────────────────────────

    public function test_a_locked_record_says_why_and_has_no_buttons(): void
    {
        $this->records = [
            ['id' => 5, 'name' => '@', 'type' => 'NS', 'content' => 'ns1.acme.test', 'ttl' => 300, 'is_protected' => true],
            ['id' => 6, 'name' => 'eu', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 300, 'read_only' => true, 'read_only_reason' => 'geo'],
        ];
        $html = $this->get('records', ['zone' => '9']);
        $this->assertStringContainsString('Your domain needs this record to work, so it is locked.', $html);
        $this->assertStringContainsString('set by a routing rule', $html);
        $this->assertStringNotContainsString('&amp;edit=', $html);
        $this->assertStringNotContainsString('customAction=record-delete', $html);

        $html = $this->get('records', ['zone' => '9', 'edit' => '5']);
        $this->assertStringContainsString('Add a record', $html, 'a typed-in address does not open it either');
    }

    public function test_editing_a_type_the_form_does_not_offer_keeps_the_type(): void
    {
        $this->records = [['id' => 5, 'name' => '@', 'type' => 'ALIAS', 'content' => 'lb.example.net', 'ttl' => 300]];
        $html = $this->get('records', ['zone' => '9', 'edit' => '5']);
        $this->assertSame('ALIAS', self::field($html, 'type'), 'up to 1.9.9 it opened as type A');
        $this->assertSame(0, self::dom($html)->query("//select[@name='type']")->length);

        $this->post('do-record-update', ['record_id' => '5', 'type' => 'ALIAS', 'name' => '@', 'content' => 'lb2.example.net', 'ttl' => '300']);
        $this->assertSame(['name' => '@', 'content' => 'lb2.example.net', 'ttl' => 300], $this->api->callsTo('PATCH', '/api/v1/zones/9/records/5')[0]['body']);

        $_SESSION['paneldns_csrf_500'] = 'tok';
        $this->assertStringContainsString('Choose a record type', $this->post('do-record-create', ['type' => 'DNAME', 'content' => 'x.example.net']), 'not for a new record');
    }

    public function test_priority_goes_only_with_the_types_that_have_one(): void
    {
        $this->post('do-record-create', ['type' => 'A', 'name' => 'a', 'content' => '192.0.2.1', 'priority' => '10']);
        $this->assertArrayNotHasKey('priority', $this->api->callsTo('POST', '/api/v1/zones/9/records')[0]['body']);

        $_SESSION['paneldns_csrf_500'] = 'tok';
        $this->assertStringContainsString('MX records need a priority', $this->post('do-record-create', ['type' => 'MX', 'name' => '@', 'content' => 'mail.example.com']));
        $this->assertCount(1, $this->api->callsTo('POST', '/api/v1/zones/9/records'));
    }

    // ── DNSSEC off (DNSSEC-OFF-01) ─────────────────────────────────────────────

    public function test_dnssec_is_not_switched_off_before_the_registrar_entry_is_gone(): void
    {
        $this->assertStringContainsString('remove the DS record', $this->get('records', ['zone' => '9']));
        $html = $this->post('do-dnssec-toggle', ['enable' => '0']);
        $this->assertSame([], $this->api->callsTo('POST', '/api/v1/zones/9/dnssec'));
        $this->assertStringContainsString('Remove the DS record at your registrar first', $html);
    }

    public function test_dnssec_that_waits_for_the_registrar_is_not_called_off(): void
    {
        $pending = ['ok' => true, 'data' => ['enabled' => true, 'disable_pending' => true]];
        $this->api->on('POST', '/api/v1/zones/9/dnssec', FakeApi::json(200, $pending))
            ->on('GET', '/api/v1/zones/9/dnssec', FakeApi::json(200, $pending));

        $html = $this->post('do-dnssec-toggle', ['enable' => '0', 'ds_removed' => '1']);

        $this->assertSame(['enable' => false], $this->api->callsTo('POST', '/api/v1/zones/9/dnssec')[0]['body']);
        $this->assertStringContainsString('Waiting for your registrar', $html);
        $this->assertStringNotContainsString('DNSSEC is off', $html);
        $this->assertStringNotContainsString('Turn DNSSEC off', $html, 'nothing left to press');
    }

    // ── Approval (APPROVAL-01) ─────────────────────────────────────────────────

    /** @dataProvider approvalProvider */
    public function test_a_change_that_waits_for_approval_says_so(string $method, string $path, string $action, array $post): void
    {
        $this->api->on($method, $path, FakeApi::json(202, ['ok' => true, 'data' => ['pending_change_id' => 8]]));
        $html = $this->post($action, $post);
        $this->assertStringContainsString('Sent for approval.', $html);
        foreach (['Record added', 'Record saved', 'Record deleted'] as $done) $this->assertStringNotContainsString($done, $html);
    }

    public static function approvalProvider(): array
    {
        $r = ['type' => 'A', 'name' => 'www', 'content' => '192.0.2.1'];
        return [
            'add'    => ['POST', '/api/v1/zones/9/records', 'do-record-create', $r],
            'edit'   => ['PATCH', '/api/v1/zones/9/records/5', 'do-record-update', $r + ['record_id' => '5']],
            'delete' => ['DELETE', '/api/v1/zones/9/records/5', 'do-record-delete', ['record_id' => '5']],
        ];
    }

    // ── Confirmations (DELETE-CONFIRM-01, IMPORT-CONFIRM-01) ───────────────────

    /** @dataProvider wrongNameProvider */
    public function test_a_domain_is_deleted_only_when_its_name_is_typed(array $post): void
    {
        $html = $this->post('do-zone-delete', $post);
        $this->assertSame([], $this->api->callsTo('DELETE', '/api/v1/zones/9'));
        $this->assertStringContainsString('Nothing was deleted', $html);
        $this->assertStringContainsString('Type example.com to confirm', $html);
    }

    public static function wrongNameProvider(): array
    {
        return ['nothing' => [[]], 'another name' => [['confirm_name' => 'example.org']]];
    }

    public function test_the_delete_page_shows_the_record(): void
    {
        $this->api->on('GET', '/api/v1/zones/9/records/5', FakeApi::json(200, ['ok' => true, 'data' => $this->records[0]]));
        $html = $this->get('record-delete', ['zone' => '9', 'record' => '5']);
        $this->assertStringContainsString('www.example.com', $html);
        $this->assertStringContainsString('192.0.2.7', $html);
        $this->assertSame([], $this->api->callsTo('DELETE', '/api/v1/zones/9/records/5'), 'opening it deletes nothing');
    }

    public function test_an_import_needs_the_box_and_keeps_the_text(): void
    {
        $html = $this->post('do-zone-import', ['zone_file' => "@ 3600 IN A 192.0.2.1\n"]);
        $this->assertSame([], $this->api->callsTo('POST', '/api/v1/zones/9/import'));
        $this->assertStringContainsString('Nothing was changed', $html);
        $this->assertStringContainsString('@ 3600 IN A 192.0.2.1', $html);
    }

    // ── Overview (PAY-LINK-01, RECORD-LIMIT-01) ────────────────────────────────

    private static function overview(array $vars): string
    {
        return (string) preg_replace('/\s+/', ' ', MiniSmarty::file('templates/client/overview.tpl', $vars + [
            'serviceid' => 500, 'ui_css' => '', 'ui_js' => '', 'paneldns_sub_client_id' => 42, 'paneldns_can_manage' => true,
            'paneldns_manage_reason' => null, 'paneldns_notice' => null, 'service_suspended' => false, 'paneldns_status' => 'active',
            'paneldns_usage' => ['zones' => 2, 'records' => 111], 'paneldns_limits' => ['zones' => 5, 'records' => 100],
            'paneldns_error' => null, 'paneldns_nameservers' => ['ns1.acme.test'], 'paneldns_zones_health' => null,
        ]));
    }

    public function test_the_record_total_is_not_compared_with_the_limit_of_one_domain(): void
    {
        $html = (string) preg_replace('/\s+/', ' ', strip_tags(self::overview([])));
        $this->assertStringContainsString('2 of 5 domains used. 111 records in total. Up to 100 records per domain.', $html);
        $this->assertStringNotContainsString('111 of 100', $html);
    }

    public function test_a_suspended_customer_gets_a_way_to_pay(): void
    {
        $vars = ['service_suspended' => true, 'paneldns_can_manage' => false, 'paneldns_manage_reason' => 'This service is suspended, so you cannot change your DNS right now.'];
        $html = self::overview($vars);
        $this->assertStringContainsString('clientarea.php?action=invoices', $html);
        $this->assertStringNotContainsString('customAction=zones', $html);
        $this->assertStringContainsString('viewinvoice.php?id=88', self::overview($vars + ['unpaidInvoice' => 88]));
    }
}
