<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * DRIFT-CURSOR-01 and DRIFT-MARK-01 (v1.10.0).
 *
 * Up to 1.9.9 the daily sync took the 100 services with the oldest `lastupdate`, a column
 * it hardly ever changed, so an installation with more services had the same 100 checked
 * every day. And a service it had marked Suspended itself was taken for one WHMCS had
 * suspended: the next day it suspended the customer in PanelDNS again.
 *
 * @covers \PanelDnsResellerDriftSync
 * @covers \PanelDnsResellerService
 */
final class DriftCursorTest extends TestCase
{
    /** @var array<int,object> tblhosting rows by service id */
    private array $services = [];
    private ?string $cursor = null;
    /** @var array<int,string> sub-client id => status */
    private array $upstream = [];
    private FakeApi $api;

    protected function setUp(): void
    {
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__activity_log'] = [];
        $this->api = new FakeApi();
        $api = $this->api;
        PanelDnsResellerDriftSync::$apiFactory = fn () => $api;
        PanelDnsResellerService::$apiFactory   = fn () => $api;

        // A small tblhosting/tblconfiguration that keeps what is written to it.
        Capsule::$handler = function (FakeQuery $q, string $op, $arg) {
            if ($q->baseTable() === 'tblconfiguration') {
                if ($op === 'value')  return $this->cursor;
                if ($op === 'exists') return $this->cursor !== null;
                if ($op === 'update' || $op === 'insert') $this->cursor = $arg['value'];
                return null;
            }
            if ($q->baseTable() === 'tblservers') {
                return (object) ['id' => 1, 'hostname' => 'paneldns.test', 'secure' => 1, 'accesshash' => 'k'];
            }
            if ($op === 'get') {
                $rows = array_filter($this->services, function (object $s) use ($q) {
                    foreach ($q->wheres as [$col, $cmp, $v]) {
                        if ($col !== 'tblhosting.id') continue;
                        if ($cmp === '>' && !($s->service_id > $v)) return false;
                        if ($cmp === '<=' && !($s->service_id <= $v)) return false;
                    }
                    return true;
                });
                ksort($rows);
                return array_map(fn (object $s) => clone $s, array_slice(array_values($rows), 0, $q->limit));
            }
            $id = (int) ($q->whereValue('id') ?? $q->whereValue('tblhosting.id'));
            if ($op === 'value') return $this->services[$id]->{$arg} ?? null;
            if ($op === 'update') {
                foreach ($arg as $k => $v) $this->services[$id]->{$k} = $v;
                return 1;
            }
            return null;
        };
    }

    protected function tearDown(): void
    {
        PanelDnsResellerDriftSync::$apiFactory = null;
        PanelDnsResellerService::$apiFactory = null;
        Capsule::reset();
    }

    private function service(int $id, string $whmcs = 'Active', string $panelDns = 'active', string $notes = ''): void
    {
        $sub = 1000 + $id;
        $this->services[$id] = (object) [
            'service_id' => $id, 'domainstatus' => $whmcs, 'paneldns_id' => (string) $sub, 'server_id' => 1,
            'notes' => $notes, 'servertype' => 'paneldnsreseller', 'username' => (string) $sub,
        ];
        $this->upstream[$sub] = $panelDns;
        $answer = fn () => FakeApi::json(200, ['ok' => true, 'data' => ['id' => $sub, 'status' => $this->upstream[$sub]]]);
        $this->api->on('GET', "/api/v1/sub-clients/{$sub}", $answer);
        $this->api->on('PATCH', "/api/v1/sub-clients/{$sub}", function (array $q, ?array $body) use ($sub, $answer) {
            $this->upstream[$sub] = $body['status'] ?? $this->upstream[$sub];
            return $answer();
        });
    }

    /** @return list<int> the services one run looked up */
    private function run_(): array
    {
        $this->api->calls = [];
        PanelDnsResellerDriftSync::run();
        return array_values(array_map(
            fn (array $c) => (int) substr($c['path'], strlen('/api/v1/sub-clients/')) - 1000,
            array_filter($this->api->calls, fn (array $c) => $c['method'] === 'GET')
        ));
    }

    // ── Cursor ─────────────────────────────────────────────────────────────────

    public function test_every_service_is_checked_in_turn(): void
    {
        foreach (range(1, 250) as $id) $this->service($id);

        $this->assertSame(range(1, 100), $this->run_());
        $this->assertSame('100', $this->cursor);
        $this->assertSame(range(101, 200), $this->run_());
        // The end is reached: the rest of the run starts again at the beginning.
        $this->assertSame([...range(201, 250), ...range(1, 50)], $this->run_());
        $this->assertSame(range(51, 150), $this->run_());
    }

    public function test_a_small_installation_is_checked_completely_every_day(): void
    {
        foreach ([3, 8, 9] as $id) $this->service($id);
        $this->assertSame([3, 8, 9], $this->run_());
        $this->assertSame([3, 8, 9], $this->run_());
    }

    public function test_a_rate_limit_continues_with_the_service_it_stopped_at(): void
    {
        foreach (range(1, 5) as $id) $this->service($id);
        $this->api->on('GET', '/api/v1/sub-clients/1003', FakeApi::json(429, ['message' => 'Too Many Attempts.'], ['Retry-After' => '1']));
        $this->run_();
        $this->assertSame('2', $this->cursor);
    }

    public function test_a_broken_position_starts_at_the_beginning(): void
    {
        foreach ([3, 8] as $id) $this->service($id);
        $this->cursor = "8' OR 1";
        $this->assertSame([3, 8], $this->run_());
    }

    // ── Marker ─────────────────────────────────────────────────────────────────

    public function test_a_service_the_sync_suspended_is_not_suspended_upstream_again(): void
    {
        $this->service(5, 'Active', 'suspended', 'VIP customer');

        $this->run_();
        $this->assertSame('Suspended', $this->services[5]->domainstatus);
        $this->assertStringContainsString(PanelDnsResellerDriftSync::SUSPENDED_MARKER, $this->services[5]->notes);
        $this->assertStringContainsString('VIP customer', $this->services[5]->notes, 'staff notes are kept');

        // The reseller lifts the suspension in PanelDNS.
        $this->upstream[1005] = 'active';
        $GLOBALS['__activity_log'] = [];
        $this->run_();

        $this->assertSame('active', $this->upstream[1005], 'PanelDNS is not suspended again');
        $this->assertSame('Suspended', $this->services[5]->domainstatus, 'and WHMCS still decides about its own status');
        $this->assertStringContainsString('"service_id":5', implode("\n", $GLOBALS['__activity_log']), 'staff are told');
    }

    public function test_a_whmcs_suspension_is_still_enforced(): void
    {
        $this->service(5, 'Suspended', 'active', 'overdue');
        $this->run_();
        $this->assertSame('suspended', $this->upstream[1005]);
    }

    /** @dataProvider commandProvider */
    public function test_a_whmcs_command_removes_the_marker(string $command): void
    {
        $this->service(5, 'Suspended', 'suspended', "VIP customer\n" . PanelDnsResellerDriftSync::SUSPENDED_MARKER);
        $this->api->on('DELETE', '/api/v1/sub-clients/1005', FakeApi::json(200, ['ok' => true, 'data' => null]));

        $r = PanelDnsResellerService::run($command, [
            'serviceid' => 5, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'model' => (object) ['id' => 5, 'dedicatedip' => '1005'],
        ]);

        $this->assertSame('success', $r);
        $this->assertSame('VIP customer', $this->services[5]->notes);
    }

    public static function commandProvider(): array
    {
        return ['suspend' => ['suspendAccount'], 'unsuspend' => ['unsuspendAccount'], 'terminate' => ['terminateAccount']];
    }

    public function test_the_marker_goes_when_the_service_is_active_again(): void
    {
        $this->service(5, 'Active', 'active', "a\n" . PanelDnsResellerDriftSync::SUSPENDED_MARKER . "\nb");
        $this->run_();
        $this->assertSame("a\nb", $this->services[5]->notes);
    }

    // ── Server Sync id (SYNC-ID-01) ────────────────────────────────────────────

    public function test_the_sub_client_id_is_copied_to_username_for_server_sync(): void
    {
        $this->service(5);
        $this->services[5]->username = 'exampleco';
        $this->run_();
        $this->assertSame('1005', $this->services[5]->username);
    }
}
