<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * TERM-ZONES-02 (v1.9.7): Terminate (and the grace-period cron) makes one call,
 * DELETE /api/v1/sub-clients/{id}, and leaves the zones to PanelDNS.
 *
 * Since PanelDNS 3.106.1 that call deletes the sub-client's zones itself
 * (SubClientController::destroy, SEC-SUBCLIENT-DELETE-ZONES-01) and keeps Panel Sync zones,
 * which go back to the org rather than being deleted from DNS (PSYNC-OWNERS-01). It keeps the
 * sub-client and answers 502 if a zone cannot be deleted. 1.9.6 (TERM-ZONES-01) listed and
 * deleted every zone first, so it deleted the Panel Sync zones the server keeps.
 *
 * @covers \PanelDnsResellerService
 * @covers \PanelDnsResellerHooks
 */
final class TerminateZonesTest extends TestCase
{
    private const SUB = 42;

    private FakeApi $api;

    protected function setUp(): void
    {
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__activity_log'] = [];
        $this->api = new FakeApi();
        $api = $this->api;
        PanelDnsResellerService::$apiFactory = fn () => $api;
        PanelDnsResellerHooks::$apiFactory = fn () => $api;
        // A listing and per-zone deletes are answered, so a regression that goes back to
        // deleting zones itself shows up in the call log rather than as a 404.
        $this->api->on('GET', '/api/v1/zones', FakeApi::json(200, ['ok' => true, 'data' => [
            ['id' => 1, 'name' => 'a.test', 'sub_client_id' => self::SUB],
            ['id' => 2, 'name' => 'synced.test', 'sub_client_id' => self::SUB],
        ], 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 2]]));
        $this->api->on('DELETE', '/api/v1/zones/1', FakeApi::json(200, ['ok' => true, 'data' => null]));
        $this->api->on('DELETE', '/api/v1/zones/2', FakeApi::json(200, ['ok' => true, 'data' => null]));
    }

    protected function tearDown(): void
    {
        Capsule::reset();
        PanelDnsResellerService::$apiFactory = null;
        PanelDnsResellerHooks::$apiFactory = null;
    }

    private function subClientDelete(array $response): void
    {
        $this->api->on('DELETE', '/api/v1/sub-clients/' . self::SUB, $response);
    }

    private function terminate(array $over = []): string
    {
        return PanelDnsResellerService::run('terminateAccount', $over + [
            'serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'configoption11' => '0', 'model' => (object) ['id' => 500, 'dedicatedip' => (string) self::SUB],
        ]);
    }

    /** Method + path of every call, in order. */
    private function calls(): array
    {
        return array_values(array_map(fn (array $c) => $c['method'] . ' ' . $c['path'], $this->api->calls));
    }

    private function log(): string
    {
        return implode("\n", $GLOBALS['__activity_log']);
    }

    // ── TerminateAccount ───────────────────────────────────────────────────────

    public function test_terminate_makes_one_call_and_never_touches_zones(): void
    {
        $this->subClientDelete(FakeApi::json(200, ['ok' => true, 'data' => ['zones_deleted' => 1]]));

        $this->assertSame('success', $this->terminate());

        // Zone 2 stands for a Panel Sync zone: the server keeps it, so the module must not
        // list or delete anything itself.
        $this->assertSame(['DELETE /api/v1/sub-clients/' . self::SUB], $this->calls());
        $this->assertStringContainsString('deleted sub-client 42 and 1 zone(s)', $this->log());
    }

    public function test_a_server_refusal_keeps_the_service_retryable(): void
    {
        // PanelDNS kept the sub-client because a zone could not be deleted.
        $this->subClientDelete(FakeApi::json(502, ['ok' => false, 'code' => 502,
            'error' => "1 of the sub-client's zones could not be deleted, so the sub-client was kept. Try again."]));

        $result = $this->terminate();

        $this->assertStringContainsString('sub-client #42 was not deleted', $result);
        $this->assertStringContainsString('could not be deleted', $result);
        $this->assertStringContainsString('Run Terminate again', $result);
        $this->assertSame(['DELETE /api/v1/sub-clients/' . self::SUB], $this->calls());
    }

    public function test_an_already_deleted_sub_client_is_success(): void
    {
        $this->subClientDelete(FakeApi::json(404, ['ok' => false, 'error' => 'Not found.', 'code' => 404]));

        $this->assertSame('success', $this->terminate());
        $this->assertSame(['DELETE /api/v1/sub-clients/' . self::SUB], $this->calls());
    }

    public function test_the_refused_zone_warning_is_logged(): void
    {
        $this->subClientDelete(FakeApi::json(200, ['ok' => true, 'data' => ['zones_deleted' => 2],
            'warning' => 'The DNS server refused to delete a.test; PanelDNS deleted it and will retry.']));

        $this->assertSame('success', $this->terminate());
        $this->assertStringContainsString('Warning from PanelDNS: The DNS server refused to delete a.test', $this->log());
    }

    public function test_an_older_server_that_reports_no_zone_count_is_flagged(): void
    {
        // PanelDNS before 3.106.1: deletes only the row, answers {ok:true}.
        $this->subClientDelete(FakeApi::json(200, ['ok' => true]));

        $this->assertSame('success', $this->terminate());
        $this->assertStringContainsString('did not report deleting its zones', $this->log());
    }

    public function test_a_grace_period_terminate_only_suspends(): void
    {
        $this->api->on('PATCH', '/api/v1/sub-clients/' . self::SUB, FakeApi::json(200, ['ok' => true, 'data' => ['id' => self::SUB]]));
        Capsule::$handler = fn (FakeQuery $q, string $op) => $op === 'value' ? '' : null;

        $this->assertSame('success', $this->terminate(['configoption11' => '14']));
        $this->assertSame(['PATCH /api/v1/sub-clients/' . self::SUB], $this->calls());
    }

    // ── Grace-period cron ──────────────────────────────────────────────────────

    private function runGraceCron(): void
    {
        $row = (object) [
            'service_id' => 500, 'sub_client_id' => (string) self::SUB, 'notes' => "keep\n[paneldns-grace:2000-01-01]",
            'server_hostname' => 'paneldns.test', 'server_key' => 'k', 'server_secure' => 1, 'server_port' => 443,
        ];
        Capsule::$handler = fn (FakeQuery $q, string $op) => $op === 'get' ? [$row] : null;
        PanelDnsResellerHooks::processExpiredGracePeriods();
    }

    public function test_the_grace_cron_makes_one_call_and_clears_the_marker(): void
    {
        $this->subClientDelete(FakeApi::json(200, ['ok' => true, 'data' => ['zones_deleted' => 3]]));

        $this->runGraceCron();

        $this->assertSame(['DELETE /api/v1/sub-clients/' . self::SUB], $this->calls());
        $this->assertCount(1, Capsule::ops('update', 'tblhosting'), 'the grace marker is cleared');
        $this->assertStringContainsString('deleted sub-client 42 and 3 zone(s)', $this->log());
    }

    public function test_the_grace_cron_keeps_the_marker_when_the_server_keeps_the_sub_client(): void
    {
        $this->subClientDelete(FakeApi::json(502, ['ok' => false, 'code' => 502,
            'error' => "1 of the sub-client's zones could not be deleted, so the sub-client was kept. Try again."]));

        $this->runGraceCron();

        $this->assertSame(['DELETE /api/v1/sub-clients/' . self::SUB], $this->calls());
        $this->assertSame([], Capsule::ops('update', 'tblhosting'), 'the marker stays so the next cron retries');
        $this->assertStringContainsString('grace delete failed for sub-client 42', $this->log());
    }
}
