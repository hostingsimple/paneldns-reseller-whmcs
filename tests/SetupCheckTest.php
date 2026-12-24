<?php

use PHPUnit\Framework\TestCase;

/**
 * TESTCONN-01 and SETUP-CHECK-01 (v1.10.0): WHMCS's own Test Connection button, and the
 * same check as a button on a service.
 *
 * Up to 1.9.9 there was no paneldnsreseller_TestConnection function, so the button on
 * WHMCS's server page did nothing useful, and nothing said that a token was about to
 * expire or could not do its work.
 *
 * @covers \PanelDnsResellerService
 */
final class SetupCheckTest extends TestCase
{
    private FakeApi $api;

    protected function setUp(): void
    {
        PanelDnsResellerApi::resetRateLimitState();
        \WHMCS\Cache\Store::clear();
        WhmcsLocalApi::$answers = [];
        $GLOBALS['__activity_log'] = [];
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        $this->api = (new FakeApi())->on('GET', '/api/v1/summary', FakeApi::json(200, ['ok' => true, 'data' => ['org' => ['id' => 3]]]));
        $api = $this->api;
        PanelDnsResellerService::$apiFactory = fn () => $api;
    }

    protected function tearDown(): void
    {
        PanelDnsResellerService::$apiFactory = null;
        WhmcsLocalApi::$answers = [];
        unset($GLOBALS['__local_api_handler']);
    }

    private const PARAMS = ['serverhostname' => 'paneldns.test', 'serversecure' => true];

    private static function token(array $over = []): array
    {
        return array_merge([
            'name' => 'WHMCS', 'preset' => 'billing', 'org' => ['id' => 3, 'name' => 'Acme', 'slug' => 'acme'],
            'scopes' => ['zones:read', 'zones:write', 'records:read', 'records:write', 'sub_clients:read', 'sub_clients:write'],
            'restricted' => false, 'expires_at' => '2027-06-01T00:00:00Z', 'days_left' => 123, 'ip_restricted' => true,
            'default_dns_server' => ['id' => 3, 'name' => 'ns'],
        ], $over);
    }

    private function answerWith(array $token): void
    {
        $this->api->on('GET', '/api/v1/token', FakeApi::json(200, ['ok' => true, 'data' => $token]));
    }

    public function test_whmcs_gets_the_shape_it_documents(): void
    {
        $this->answerWith(self::token());
        $r = paneldnsreseller_TestConnection(self::PARAMS);
        $this->assertSame(['success', 'error'], array_keys($r));
        $this->assertTrue($r['success']);
        $this->assertSame('The API token has 123 days left.', $r['error']);
        $this->assertSame('success', paneldnsreseller_checkSetup(self::PARAMS));
    }

    public function test_an_older_panel_dns_without_the_token_endpoint_passes(): void
    {
        $this->assertSame(['success' => true, 'error' => ''], paneldnsreseller_TestConnection(self::PARAMS));
    }

    /** @dataProvider brokenProvider */
    public function test_what_breaks_the_module_fails_the_test(array $token, string $says): void
    {
        $this->answerWith(self::token($token));
        $r = paneldnsreseller_TestConnection(self::PARAMS);
        $this->assertFalse($r['success']);
        $this->assertStringContainsString($says, $r['error']);
        $this->assertStringContainsString($says, paneldnsreseller_checkSetup(self::PARAMS));
    }

    public static function brokenProvider(): array
    {
        return [
            'limited to some domains' => [['restricted' => true], 'limited to selected domains'],
            'cannot make customers'   => [['scopes' => ['zones:read', 'zones:write', 'records:read', 'records:write', 'sub_clients:read']], 'sub_clients:write'],
        ];
    }

    /** @dataProvider warningProvider */
    public function test_what_only_needs_attention_is_said_but_does_not_fail(array $token, string $says): void
    {
        $this->answerWith(self::token($token));
        $r = paneldnsreseller_TestConnection(self::PARAMS);
        $this->assertTrue($r['success']);
        $this->assertStringContainsString($says, $r['error']);
        // WHMCS shows only "success" here, so it is in the Activity Log too.
        $this->assertStringContainsString($says, implode("\n", $GLOBALS['__activity_log']));
        $this->assertStringContainsString($says, paneldnsreseller_checkSetup(self::PARAMS));
    }

    public static function warningProvider(): array
    {
        return [
            'cannot edit records' => [['scopes' => ['zones:read', 'zones:write', 'records:read', 'sub_clients:read', 'sub_clients:write']], 'records:write'],
            'expires soon'        => [['days_left' => 5], 'expires in 5 days'],
            'expires tomorrow'    => [['days_left' => 1], 'expires in 1 day.'],
            'expires today'       => [['days_left' => 0], 'expires today'],
            'no default server'   => [['default_dns_server' => null], 'no default DNS server'],
        ];
    }

    public function test_a_product_with_its_own_dns_server_needs_no_default(): void
    {
        $this->answerWith(self::token(['default_dns_server' => null]));
        $this->assertSame('success', paneldnsreseller_checkSetup(self::PARAMS + ['configoption14' => '12']));
    }

    public function test_a_token_with_every_scope_or_without_an_end_date_is_fine(): void
    {
        $this->answerWith(self::token(['scopes' => ['*'], 'expires_at' => null, 'days_left' => null]));
        $this->assertSame(['success' => true, 'error' => ''], paneldnsreseller_TestConnection(self::PARAMS));
    }

    public function test_a_missing_email_template_is_said(): void
    {
        $this->answerWith(self::token());
        WhmcsLocalApi::$answers['GetEmailTemplates'] = ['result' => 'success', 'emailtemplates' => ['emailtemplate' => [['name' => 'Other']]]];
        $r = paneldnsreseller_TestConnection(self::PARAMS);
        $this->assertTrue($r['success']);
        $this->assertStringContainsString('"PanelDNS Reseller Welcome" does not exist', $r['error']);

        WhmcsLocalApi::$answers['GetEmailTemplates'] = ['result' => 'error'];
        $this->assertSame('success', paneldnsreseller_checkSetup(self::PARAMS), 'WHMCS did not say: no guess');
    }

    /** @dataProvider noConnectionProvider */
    public function test_a_refused_or_missing_connection_fails(array $response, string $says): void
    {
        $this->api->on('GET', '/api/v1/summary', $response);
        $r = paneldnsreseller_TestConnection(self::PARAMS);
        $this->assertFalse($r['success']);
        $this->assertStringContainsString($says, $r['error']);
        $this->assertStringNotContainsString('secret-detail', $r['error']);
        $this->assertSame([], $this->api->callsTo('GET', '/api/v1/token'));
    }

    public static function noConnectionProvider(): array
    {
        return [
            'wrong token' => [FakeApi::json(401, ['message' => 'secret-detail']), 'wrong, expired or deleted'],
            'no answer'   => [['status' => 0, 'body' => null, 'headers' => [], 'curl_error' => 'secret-detail', 'curl_errno' => 7, 'primary_ip' => ''], 'did not answer'],
        ];
    }
}
