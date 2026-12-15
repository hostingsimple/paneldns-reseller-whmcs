<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../modules/servers/paneldnsreseller/paneldnsreseller.php'; // PANELDNS_RESELLER_MODULE_VERSION

/**
 * UA-VERSION-01 (v1.9.9): the User-Agent names the module and its real release version.
 * PanelDNS (3.178.2+, MKTG-INTEGRATIONS-01) records which integration an org uses from it.
 * Up to 1.9.8 it sent "paneldns-whmcs/0.1.0" from a constant nobody bumped.
 *
 * @covers \PanelDnsResellerApi
 * @covers \PanelDnsResellerModule
 */
final class UserAgentVersionTest extends TestCase
{
    /** PanelDNS's pattern for this module (App\Services\Marketing\ApiClients::CLIENTS['whmcs']). */
    private const PANELDNS_WHMCS_PATTERN = '#^paneldns-whmcs/#i';

    private static function root(): string
    {
        return dirname(__DIR__);
    }

    public function test_the_request_sends_the_module_release_version(): void
    {
        $api = new class ('https://paneldns.example', 'k', PanelDnsResellerApi::MODE_RESELLER) extends PanelDnsResellerApi {
            public function headers(): array { return $this->requestHeaders(); }
        };

        $this->assertContains('User-Agent: paneldns-whmcs/' . PanelDnsResellerModule::VERSION, $api->headers());
        $this->assertSame('paneldns-whmcs/' . PANELDNS_RESELLER_MODULE_VERSION, PanelDnsResellerApi::userAgent());
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', PanelDnsResellerModule::VERSION);
        $this->assertNotSame('0.1.0', PanelDnsResellerModule::VERSION);
    }

    public function test_paneldns_still_recognises_it_as_the_whmcs_integration(): void
    {
        $this->assertMatchesRegularExpression(self::PANELDNS_WHMCS_PATTERN, PanelDnsResellerApi::userAgent());
    }

    public function test_transport_uses_the_request_headers_and_no_second_version(): void
    {
        $src = (string) file_get_contents(self::root() . '/shared/PanelDnsApi.php');
        $this->assertStringContainsString('$headers = $this->requestHeaders();', $src);
        $this->assertStringNotContainsString('WHMCS_PANELDNS_API_VERSION', $src);
        $this->assertDoesNotMatchRegularExpression("/paneldns-whmcs\\/'\\s*\\.\\s*'?\\d/", $src, 'a literal version in the User-Agent');
    }

    /** hooks.php (drift sync, grace cron, domain hooks) loads lib/PanelDnsApi.php without paneldnsreseller.php. */
    public function test_the_hooks_path_reports_the_same_version(): void
    {
        $lib = self::root() . '/modules/servers/paneldnsreseller/lib/PanelDnsApi.php';
        $code = "define('WHMCS', 'test'); require " . var_export($lib, true) . '; echo PanelDnsResellerApi::userAgent();';
        // An argument list, not a shell string: no quoting differences between Windows and Linux.
        $proc = proc_open([PHP_BINARY, '-n', '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($proc);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($proc);

        $this->assertSame('paneldns-whmcs/' . PanelDnsResellerModule::VERSION, $out, $err);
    }

    public function test_build_default_and_changelog_agree(): void
    {
        $v = PanelDnsResellerModule::VERSION;

        $build = (string) file_get_contents(self::root() . '/build.php');
        $this->assertStringContainsString("getenv('RELEASE_VERSION') ?: '{$v}'", $build, 'build.php default version');

        $changelog = (string) file_get_contents(self::root() . '/CHANGELOG.md');
        preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $m);
        $this->assertSame($v, $m[1] ?? null, 'top CHANGELOG entry');
    }
}
