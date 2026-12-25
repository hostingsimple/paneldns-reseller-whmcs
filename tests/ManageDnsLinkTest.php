<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Authentication\CurrentUser;
use WHMCS\Database\Capsule;

/**
 * MANAGE-DNS-01 (v1.10.0), PANEL-FIRST-01 (v1.11.0): the DNS control panel, then "Quick edit", on the customer's domain page, in its menu and in
 * the client home's service list.
 *
 * @covers \PanelDnsResellerHooks
 * @covers \PanelDnsEmbeddedDnsManager
 */
final class ManageDnsLinkTest extends TestCase
{
    private object|null $domain;
    /** @var list<object> */
    private array $services;

    protected function setUp(): void
    {
        Capsule::reset();
        \WHMCS\Cache\Store::clear();
        PanelDnsResellerApi::resetRateLimitState();
        $this->domain   = (object) ['domain' => 'Example.com', 'status' => 'Active', 'orderid' => 31];
        $this->services = [self::service(500, 30, '42')];
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        Capsule::$handler = fn (FakeQuery $q, string $op) => match (true) {
            $q->baseTable() === 'tbldomains' && $op === 'first' => $q->whereValue('userid') === 7 && $q->whereValue('id') === 3 ? $this->domain : null,
            $q->baseTable() === 'tblhosting' && $op === 'get'   => $q->whereValue('tblhosting.userid') === 7 ? $this->services : [],
            default => null,
        };
        $_GET = $_SESSION = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__local_api_handler'], $_SERVER['REQUEST_METHOD']);
        Capsule::reset();
        $_GET = $_SESSION = [];
    }

    private static function service(int $id, int $order, string $sub): object
    {
        return (object) ['service_id' => $id, 'order_id' => $order, 'sub_client_id' => $sub];
    }

    public function test_the_link_opens_the_domain_in_the_dns_service(): void
    {
        $this->assertSame([
            'portal_url' => 'clientarea.php?action=productdetails&id=500&customAction=portal&dnsdomain=example.com#dns-manager',
            'url' => 'clientarea.php?action=productdetails&id=500&customAction=domain&dnsdomain=example.com#dns-manager',
            'domain' => 'example.com', 'service_id' => 500,
        ], PanelDnsResellerHooks::manageLinkForDomain(7, 3));

        $q = Capsule::ops('get', 'tblhosting')[0];
        $this->assertTrue($q->hasWhere('tblhosting.userid', '=', 7));
        $this->assertTrue($q->hasWhere('tblhosting.domainstatus', '=', 'Active'));
    }

    public function test_no_link_when_it_would_not_work(): void
    {
        $this->assertNull(PanelDnsResellerHooks::manageLinkForDomain(8, 3), "another customer's domain");
        $this->assertNull(PanelDnsResellerHooks::manageLinkForDomain(0, 3));

        $this->services = [self::service(500, 30, '203.0.113.5')];
        $this->assertNull(PanelDnsResellerHooks::manageLinkForDomain(7, 3), 'the service is not set up');

        $this->services = [];
        $this->assertNull(PanelDnsResellerHooks::manageLinkForDomain(7, 3));

        $this->services = [self::service(500, 30, '42')];
        $this->domain->status = 'Expired';
        $this->assertNull(PanelDnsResellerHooks::manageLinkForDomain(7, 3));
    }

    public function test_with_several_services_only_the_one_of_the_same_order_is_linked(): void
    {
        $this->services = [self::service(500, 30, '42'), self::service(501, 31, '43')];
        $this->assertSame(501, PanelDnsResellerHooks::manageLinkForDomain(7, 3)['service_id']);

        $this->services = [self::service(500, 30, '42'), self::service(501, 29, '43')];
        $this->assertNull(PanelDnsResellerHooks::manageLinkForDomain(7, 3), 'no guess');
    }

    private static function hook(string $point): \Closure
    {
        static $hooks = null;
        if ($hooks === null) {
            $hooks = [];
            $src = (string) file_get_contents(__DIR__ . '/../modules/servers/paneldnsreseller/hooks.php');
            preg_match_all('/^add_hook\(\'(ClientArea\w+)\', 1, (function.*?^\})\);/ms', $src, $m, PREG_SET_ORDER);
            foreach ($m as [, $name, $code]) $hooks[$name] = eval('return ' . $code . ';');
        }
        return $hooks[$point];
    }

    public function test_the_domain_page_shows_the_link_escaped(): void
    {
        $this->domain->domain = 'a"b<i>.com';
        $html = self::hook('ClientAreaDomainDetailsOutput')(['domain' => (object) ['id' => 3, 'userid' => 7]]);
        // The control panel first, as the main button; Quick edit beside it.
        $this->assertMatchesRegularExpression('~^<p><a class="btn btn-primary" href="[^"]*id=500&amp;customAction=portal&amp;dnsdomain=a%22b%3Ci%3E\.com#dns-manager">Open DNS control panel</a> '
            . '<a class="btn btn-default[^"]*" href="[^"]*customAction=domain&amp;dnsdomain=[^"]*">Quick edit</a></p>$~', $html);
        $this->assertStringNotContainsString('<i>', $html);

        $this->assertSame('', self::hook('ClientAreaDomainDetailsOutput')(['domain' => (object) ['id' => 3, 'userid' => 9]]));
        $this->assertSame('', self::hook('ClientAreaDomainDetailsOutput')([]));
    }

    public function test_the_domain_menu_gets_the_link_only_on_the_domain_page(): void
    {
        $panel = new class {
            public array $children = [];
            public function addChild(string $n): object
            {
                return $this->children[$n] = new class {
                    public string $uri = '';
                    public string $label = '';
                    public int $order = 0;
                    public function setLabel($l) { $this->label = $l; return $this; }
                    public function setOrder($o) { $this->order = $o; return $this; }
                    public function setUri($u) { $this->uri = $u; return $this; }
                };
            }
        };
        $sidebar = new class($panel) {
            public function __construct(private object $panel) {}
            public function getChild(string $n): ?object { return $n === 'Domain Details Management' ? $this->panel : null; }
        };
        CurrentUser::signIn(1, 7, 1);

        self::hook('ClientAreaPrimarySidebar')($sidebar);
        $this->assertSame([], $panel->children, 'not on other pages');

        $_GET = ['action' => 'domaindetails', 'id' => '3'];
        self::hook('ClientAreaPrimarySidebar')($sidebar);
        $this->assertStringContainsString('customAction=portal&dnsdomain=example.com', $panel->children['DNS Control Panel']->uri);
        $this->assertStringContainsString('customAction=domain&dnsdomain=example.com', $panel->children['Manage DNS']->uri, 'themes know this name');
        $this->assertSame(['Open DNS control panel', 'Quick edit'], array_column($panel->children, 'label'));
        $this->assertLessThan($panel->children['Manage DNS']->order, $panel->children['DNS Control Panel']->order);

        // A theme without this panel: nothing happens.
        self::hook('ClientAreaPrimarySidebar')(new class { public function getChild(string $n) { return null; } });
        CurrentUser::reset();
    }

    public function test_the_quick_actions_offer_the_control_panel_first(): void
    {
        $sso = 'https://billing.test/clientarea.php?action=productdetails&id=500&customAction=sso#dns-manager';
        $url = PanelDnsEmbeddedDnsManager::absolutePageUrl(500, 'zones');
        $this->assertSame('https://billing.test/clientarea.php?action=productdetails&id=500&customAction=zones#dns-manager', $url);

        $actions = paneldnsreseller_CustomActions(['serviceid' => 500]);
        $this->assertCount(2, $actions);
        $seen = [];
        foreach ([0, 1] as $i) {
            [$id, $label, $run, , $permissions] = $actions[$i]->args;
            $seen[] = [$id, $label, $run()];
            $this->assertSame([PanelDnsResellerService::MANAGE_PERMISSION], $permissions);
        }
        // Our own page signs in, so a failure can offer Quick edit.
        $this->assertSame([
            ['dnspanel', 'Open DNS control panel', ['success' => true, 'redirectTo' => $sso]],
            ['managedns', 'Quick edit', ['success' => true, 'redirectTo' => $url]],
        ], $seen);
        $this->assertCount(0, paneldnsreseller_CustomActions([]));
    }

    // ── Where the link leads ───────────────────────────────────────────────────

    private ?FakeApi $api = null;

    private function open(string $name, array $zones, string $action = 'domain', array $login = ['status' => 200, 'body' => ['ok' => true, 'data' => ['login_url' => 'https://dns.acme.test/sso?token=a']]]): array
    {
        $this->api = $api = (new FakeApi())
            ->on('POST', '/api/v1/sub-clients/42/sso-token', FakeApi::json($login['status'], $login['body']))
            ->on('GET', '/api/v1/zones', FakeApi::json(200, ['ok' => true, 'data' => $zones, 'meta' => ['page' => 1, 'per_page' => 50, 'total' => count($zones)]]))
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]))
            ->on('GET', '/api/v1/zones/9/records', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 500, 'total' => 0]]));
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['dnsdomain' => $name];
        return (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500, 'userid' => 7]))->handle($action);
    }

    // ── PANEL-FIRST-01: the same domain in the control panel ───────────────────

    public function test_the_main_link_opens_the_control_panel_at_that_domain(): void
    {
        $out = $this->open('Example.com', [['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]], 'portal');
        $this->assertSame('templates/client/sso-redirect', $out['templatefile']);
        $this->assertSame('https://dns.acme.test/sso?token=a', $out['vars']['redirect_url']);
        $this->assertSame([['zone_id' => 9]], array_column($this->api->callsTo('POST', '/api/v1/sub-clients/42/sso-token'), 'body'));
    }

    public function test_a_domain_that_is_not_here_gets_the_add_page_and_no_sign_in(): void
    {
        foreach ([[], [['id' => 9, 'name' => 'example.com', 'sub_client_id' => 99]]] as $zones) {
            $out = $this->open('example.com', $zones, 'portal');
            $this->assertSame('templates/client/zone-create', $out['templatefile']);
            $this->assertSame('example.com', $out['vars']['name']);
            $this->assertSame([], $this->api->callsTo('POST', '/api/v1/sub-clients/42/sso-token'));
        }
        $this->assertSame('templates/client/zones-list', $this->open('<script>', [], 'portal')['templatefile']);
    }

    public function test_when_the_sign_in_fails_the_records_open_in_quick_edit(): void
    {
        $out = $this->open('example.com', [['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]], 'portal', ['status' => 503, 'body' => ['ok' => false, 'error' => 'x']]);
        $this->assertSame('templates/client/zone-records', $out['templatefile']);
        $this->assertSame('error', $out['vars']['flash']['type']);
        $this->assertStringContainsString('in Quick edit', $out['vars']['flash']['msg']);
    }

    public function test_it_opens_the_records_of_a_domain_that_is_here(): void
    {
        $out = $this->open('Example.com', [['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]);
        $this->assertSame('templates/client/zone-records', $out['templatefile']);
    }

    public function test_it_offers_to_add_a_domain_that_is_not(): void
    {
        $out = $this->open('example.com', [['id' => 9, 'name' => 'example.com', 'sub_client_id' => 99]]);
        $this->assertSame('templates/client/zone-create', $out['templatefile'], "another customer's zone is not opened");
        $this->assertSame('example.com', $out['vars']['name']);
    }

    public function test_a_name_that_is_not_a_domain_is_not_echoed(): void
    {
        $out = $this->open('<script>alert(1)</script>', []);
        $this->assertSame('templates/client/zones-list', $out['templatefile']);
        $this->assertNull($out['vars']['flash']);
    }
}
