<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Authentication\CurrentUser;
use WHMCS\Database\Capsule;

/**
 * CLIENT-TEXT-01 (v1.10.0): the client area is the reseller's own shop. Nothing a customer
 * reads, or finds in the page source or in a downloaded file, names PanelDNS, and API
 * messages reach them in their own words.
 *
 * @covers \PanelDnsResellerText
 * @covers \PanelDnsEmbeddedDnsManager
 * @covers \PanelDnsResellerService
 */
final class CustomerTextTest extends TestCase
{
    private const MODULE = __DIR__ . '/../modules/servers/paneldnsreseller/';
    private const BRAND  = '/panel\s*-?dns/i';

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        CurrentUser::signIn(1, 7, 1);
        $_SESSION = ['paneldns_csrf_500' => 'tok'];
        $_GET = $_POST = $_REQUEST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__local_api_handler'], $_SERVER['REQUEST_METHOD']);
        PanelDnsResellerService::$apiFactory = null;
        CurrentUser::reset();
        $_SESSION = $_GET = $_POST = $_REQUEST = [];
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
    }

    private static function api(): FakeApi
    {
        $zones = [
            ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42, 'status' => 'active', 'provider_id' => 3],
            ['id' => 10, 'name' => 'broken.com', 'sub_client_id' => 42, 'status' => 'error', 'provider_id' => null],
        ];
        $page = fn (array $rows) => FakeApi::json(200, ['ok' => true, 'data' => $rows, 'meta' => ['page' => 1, 'per_page' => 50, 'total' => count($rows)]]);
        return (new FakeApi())
            ->on('GET', '/api/v1/zones', $page($zones))
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => $zones[0]]))
            ->on('GET', '/api/v1/zones/10', FakeApi::json(200, ['ok' => true, 'data' => $zones[1]]))
            ->on('GET', '/api/v1/zones/10/records', $page([]))
            ->on('GET', '/api/v1/zones/9/records', $page([
                ['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => 300],
                ['id' => 6, 'name' => '@', 'type' => 'NS', 'content' => 'ns1.acme.test', 'ttl' => 300, 'is_protected' => true],
            ]))
            ->on('GET', '/api/v1/zones/9/records/5', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.7']]))
            ->on('GET', '/api/v1/zones/9/dnssec', FakeApi::json(200, ['ok' => true, 'data' => ['enabled' => true, 'ds_records' => ['1 13 2 AB'], 'last_synced_at' => '2026-12-01T00:00:00Z']]))
            ->on('GET', '/api/v1/sub-clients/42/summary', FakeApi::json(200, ['ok' => true, 'data' => [
                'sub_client' => ['status' => 'active'], 'usage' => ['zones' => 2, 'records' => 2], 'limits' => ['zones' => 5, 'records' => 100],
            ]]))
            ->on('POST', '/api/v1/sub-clients/42/sso-token', FakeApi::json(200, ['ok' => true, 'data' => ['login_url' => 'https://dns.acme.test/sso?token=x']]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['nameservers' => ['ns1.acme.test']]]));
    }

    /** What a page may show that is not one of our texts: the data of api(), record types and names. */
    public const DATA = ['example.com', 'broken.com', 'ns1.acme.test', 'Google Workspace', 'Microsoft 365', 'SHA-', 'Ed25519', 'ECDSA', 'Ed448', 'RSA', 'DSA',
        'AAAA', 'CNAME', 'ALIAS', 'MX', 'TXT', 'NS', 'SRV', 'CAA', 'HTTPS', 'NAPTR', 'PTR', 'TLSA', 'SSHFP', 'www', '1 13 2 AB', 'smtp.google.com', 'v=spf1 include:_spf.google.com ~all'];

    /** LANG-01: a page as a customer with this WHMCS language gets it. */
    public static function render(string $action, array $get, string $status, string $language): string
    {
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        CurrentUser::signIn(1, 7, 1);
        $_SESSION = ['paneldns_csrf_500' => 'tok'];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        return MiniSmarty::page(self::open($action, $get, $status, $language));
    }

    private static function open(string $action, array $get = [], string $status = 'Active', string $language = ''): array
    {
        $api = self::api();
        PanelDnsResellerService::$apiFactory = fn () => $api;
        $_GET     = $get;
        $_REQUEST = ['customAction' => $action] + $get;
        return PanelDnsResellerService::clientArea([
            'serviceid' => 500, 'userid' => 7, 'status' => $status, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'clientsdetails' => ['userid' => 7, 'language' => $language], 'model' => (object) ['id' => 500, 'dedicatedip' => '42'],
        ]);
    }

    /** @dataProvider pageProvider */
    public function test_no_page_names_panel_dns(string $action, array $get, string $status, string $shows): void
    {
        $html = MiniSmarty::page(self::open($action, $get, $status));
        $this->assertStringContainsString($shows, $html, 'the page meant here was rendered');
        $this->assertDoesNotMatchRegularExpression(self::BRAND, $html);
        $this->assertDoesNotMatchRegularExpression('/sub-?client|reseller|organi[sz]ation|\bprovider\b/i', strip_tags($html));
    }

    public static function pageProvider(): array
    {
        return [
            'overview'          => ['', [], 'Active', 'Manage DNS'],
            'suspended'         => ['', [], 'Suspended', 'See your invoices'],
            'domains'           => ['zones', [], 'Active', 'Your domains'],
            'records'           => ['records', ['zone' => '9'], 'Active', 'Add a record'],
            'edit'              => ['records', ['zone' => '9', 'edit' => '5'], 'Active', 'Edit this record'],
            'not live'          => ['records', ['zone' => '10'], 'Active', 'not live yet'],
            'add'               => ['zone-create', [], 'Active', 'Add a domain'],
            'import'            => ['zone-import', ['zone' => '9'], 'Active', 'Import records'],
            'choose for import' => ['zone-import', [], 'Active', 'Which domain'],
            'copy records'      => ['scan', ['zone' => '9'], 'Active', 'We cannot find every record'],
            'email'             => ['email', ['zone' => '9'], 'Active', 'Choose your email service'],
            'google'            => ['email', ['zone' => '9', 'dnsmail' => 'google'], 'Active', 'smtp.google.com'],
            'nameservers'       => ['nameservers', ['zone' => '9'], 'Active', 'Does your domain point here yet?'],
            'delete a domain'   => ['zone-delete', ['zone' => '9'], 'Active', 'Delete example.com?'],
            'delete a record'   => ['record-delete', ['zone' => '9', 'record' => '5'], 'Active', 'Delete this A record?'],
            'control panel'     => ['sso', [], 'Active', 'Opening your DNS control panel'],
        ];
    }

    public function test_every_template_is_covered_by_the_pages_above(): void
    {
        $seen = [];
        foreach (self::pageProvider() as [$action, $get, $status]) {
            $out = self::open($action, $get, $status);
            $seen[basename($out['tabOverviewReplacementTemplate'] ?? $out['templatefile'] . '.tpl')] = true;
        }
        $all = array_map('basename', glob(self::MODULE . 'templates/client/*.tpl'));
        $this->assertSame([], array_diff($all, array_keys($seen)));
    }

    public function test_no_customer_string_in_the_code_names_panel_dns(): void
    {
        $this->assertDoesNotMatchRegularExpression(self::BRAND, (string) json_encode([PanelDnsResellerRecord::GUIDED, PanelDnsResellerEmailSetup::SERVICES]));
        foreach ((new \ReflectionClass(PanelDnsResellerText::class))->getConstants() as $name => $value) {
            if ($name === 'JARGON') continue; // the list of words to keep out
            $this->assertDoesNotMatchRegularExpression(self::BRAND, (string) json_encode($name === 'MESSAGES' ? array_values($value) : $value), $name);
        }
        // Every text is in lang/ (LANG-01): none may name PanelDNS, or use its words.
        foreach (glob(self::MODULE . 'lang/*.php') as $path) {
            foreach (include $path as $key => $text) {
                $this->assertDoesNotMatchRegularExpression(self::BRAND, $text, basename($path) . ": {$key}");
                $this->assertDoesNotMatchRegularExpression('/sub-?client|\borgani[sz]ation|\breseller/i', $text, basename($path) . ": {$key}");
            }
        }

        // The name of the login button WHMCS shows customers.
        // https://developers.whmcs.com/provisioning-modules/meta-data-params/
        $this->assertDoesNotMatchRegularExpression(self::BRAND, paneldnsreseller_MetaData()['ServiceSingleSignOnLabel']);
        foreach (paneldnsreseller_CustomActions(['serviceid' => 500]) as $action) {
            $this->assertDoesNotMatchRegularExpression(self::BRAND, (string) json_encode($action));
        }
    }

    /** @dataProvider messageProvider */
    public function test_an_api_message_is_put_in_the_customers_words(int $status, string $api, string $shown): void
    {
        $this->assertSame($shown, PanelDnsEmbeddedDnsManager::clientError(['status' => $status, 'error' => $api], PanelDnsResellerLang::t('refused')));
    }

    public static function messageProvider(): array
    {
        return [
            'their domains are used up'  => [422, 'Sub-client zone limit reached (5/5).', 'You have used all 5 domains in your plan. Upgrade to add more.'],
            'the reseller is full'       => [422, 'Zone limit reached (100/100). Upgrade your plan.', 'We cannot add another domain right now. Please contact support.'],
            'a locked record'            => [422, 'This record is protected and cannot be modified.', PanelDnsResellerLang::t('locked')],
            'a frozen zone'              => [422, 'Zone is in a change freeze window.', PanelDnsResellerLang::t('paused')],
            'what they typed'            => [422, 'Record content must be a valid IPv4 address.', 'The value must be a valid IPv4 address.'],
            'an escaped value'           => [422, '&#039;x&#039; is not a valid IPv4 address.', "'x' is not a valid IPv4 address."],
            'a missing scope'            => [403, 'Token is missing scope records:write.', PanelDnsResellerLang::t('refused')],
            'an unknown message about it' => [422, 'The PanelDNS organisation has no such thing.', PanelDnsResellerLang::t('refused')],
            'not found'                  => [404, 'Not found.', 'We could not find that. It may have been deleted already.'],
        ];
    }

    public function test_staff_can_still_find_the_original_message(): void
    {
        $GLOBALS['__module_log'] = [];
        PanelDnsEmbeddedDnsManager::clientError(['status' => 403, 'error' => 'Token is missing scope records:write.'], 'x');
        $this->assertStringContainsString('missing scope records:write', (string) json_encode($GLOBALS['__module_log']));
    }

    public function test_the_downloaded_file_does_not_name_panel_dns(): void
    {
        $file = "; Zone: example.com\n; Generated by PanelDNS on 2026-12-24\n\$ORIGIN example.com.\n@ 3600 IN TXT \"; Generated by PanelDNS\"\n";
        $this->assertSame("; Zone: example.com\n\$ORIGIN example.com.\n@ 3600 IN TXT \"; Generated by PanelDNS\"\n", PanelDnsEmbeddedDnsManager::exportText($file), 'only the comment goes, never a record');
        $this->assertSame("a\r\nb", PanelDnsEmbeddedDnsManager::exportText("a\r\n;Generated by PanelDNS\r\nb"));
    }
}
