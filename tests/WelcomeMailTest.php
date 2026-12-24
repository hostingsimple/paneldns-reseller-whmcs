<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * WELCOME-LINK-01 (v1.10.0): the welcome email links to the service's page in WHMCS, and
 * staff hear about it when WHMCS does not send it.
 *
 * Up to 1.9.9 it carried a portal login link that worked for 60 seconds, a missing
 * template was never reported, and "Resend Welcome Email" answered "success" regardless.
 *
 * @covers \PanelDnsResellerWelcomeMail
 * @covers \PanelDnsResellerService
 */
final class WelcomeMailTest extends TestCase
{
    private FakeApi $api;

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        WhmcsLocalApi::$answers = [];
        $GLOBALS['__local_api'] = [];
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        $GLOBALS['__activity_log'] = [];
        $this->api = (new FakeApi())
            ->on('GET', '/api/v1/licence-status', FakeApi::json(200, ['ok' => true, 'data' => [
                'format' => 1, 'sub_status' => 'active', 'modules_unlocked' => ['whmcs-reseller'], 'expires_at' => null,
            ]]))
            ->on('POST', '/api/v1/sub-clients', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 77]]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['nameservers' => ['ns1.acme.test', 'ns2.acme.test']]]));
        $api = $this->api;
        PanelDnsResellerService::$apiFactory = fn () => $api;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__local_api_handler']);
        WhmcsLocalApi::$answers = [];
        PanelDnsResellerService::$apiFactory = null;
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
    }

    private static function params(string $dedicatedIp = ''): array
    {
        return [
            'serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'configoption1' => '5', 'configoption2' => '100', 'configoption3' => 'on',
            'clientsdetails' => ['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'jane@example.com'],
            'model' => (object) ['id' => 500, 'dedicatedip' => $dedicatedIp],
        ];
    }

    private static function mail(): array
    {
        return array_column($GLOBALS['__local_api'], 1, 0)['SendEmail'] ?? [];
    }

    public function test_the_email_links_to_the_service_page_and_lists_the_nameservers(): void
    {
        $this->assertNull(PanelDnsResellerWelcomeMail::send(500, ['nameservers' => ['ns1.a.test', 'ns2.a.test'], 'portal_url' => 'https://dns.a.test/portal/a']));

        $mail = self::mail();
        $this->assertSame('PanelDNS Reseller Welcome', $mail['messagename']);
        $this->assertSame(500, $mail['id']);
        $this->assertSame('https://billing.test/clientarea.php?action=productdetails&id=500', $mail['customvars']['dns_manage_url']);
        $this->assertSame("ns1.a.test\nns2.a.test", $mail['customvars']['dns_nameservers']);
        $this->assertSame('https://dns.a.test/portal/a', $mail['customvars']['dns_portal_url']);
    }

    public function test_an_order_with_no_email_template_still_succeeds_and_staff_are_told(): void
    {
        WhmcsLocalApi::$answers['SendEmail'] = ['result' => 'error', 'message' => 'Email Template not found'];

        $this->assertSame('success', PanelDnsResellerService::run('createAccount', self::params()));

        $log = implode("\n", $GLOBALS['__activity_log']);
        $this->assertStringContainsString('service #500 was created', $log);
        $this->assertStringContainsString('"PanelDNS Reseller Welcome" does not exist', $log);
        $this->assertStringContainsString('INSTALL.md, Step 5', $log);
    }

    /** @dataProvider failureProvider */
    public function test_resend_says_why_it_was_not_sent(array $answers, string $reason): void
    {
        WhmcsLocalApi::$answers = $answers;

        $r = PanelDnsResellerService::run('resendWelcome', self::params('77'));

        $this->assertNotSame('success', $r);
        $this->assertStringContainsString($reason, $r);
    }

    public static function failureProvider(): array
    {
        return [
            'no template'       => [['SendEmail' => ['result' => 'error', 'message' => 'Email Template not found']], 'does not exist'],
            'template disabled' => [['SendEmail' => ['result' => 'error', 'message' => 'Email Template is disabled']], 'is disabled'],
            'another refusal'   => [['SendEmail' => ['result' => 'error', 'message' => 'Mail Send Failed']], 'Mail Send Failed'],
            'no System URL'     => [['GetConfigurationValue' => ['result' => 'error']], 'System URL'],
        ];
    }

    public function test_resend_succeeds_without_minting_a_login_link(): void
    {
        $this->assertSame('success', PanelDnsResellerService::run('resendWelcome', self::params('77')));
        $this->assertSame([], $this->api->callsTo('POST', '/api/v1/sub-clients/77/sso-token'));
    }

    public function test_the_template_in_install_md_uses_only_fields_the_module_fills_in(): void
    {
        $doc = (string) file_get_contents(__DIR__ . '/../INSTALL.md');
        $this->assertSame(1, preg_match('/```html\R(.*?)```/s', $doc, $m), 'INSTALL.md has the template to paste');
        preg_match_all('/\{(?:if )?\$((?:dns|paneldns)_\w+)/', $m[1], $used);
        $fields = PanelDnsResellerWelcomeMail::mergeFields('https://billing.test/x', []);
        $this->assertContains('dns_manage_url', $used[1]);
        $this->assertContains('dns_nameservers', $used[1]);
        $this->assertSame([], array_diff($used[1], array_keys($fields)));
        $this->assertStringNotContainsString('PanelDNS', $m[1], 'customers read it');
    }
}
