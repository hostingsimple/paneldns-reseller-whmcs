<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * USAGE-SRV-01 and USAGE-OPTIN-01: UsageUpdate gets server details only, finds the services
 * itself and writes tblhosting, for products that opt in and have overage billing off.
 *
 * Up to 1.9.8 it looked for one service's id in $params, which WHMCS does not send, and
 * returned an array nothing reads.
 *
 * @covers \PanelDnsResellerService
 */
final class UsageUpdateTest extends TestCase
{
    private FakeApi $api;

    /** @var list<array> */
    private array $rows = [];

    /** @var array<int, array> service id => columns written */
    private array $written = [];

    private int $pauses = 0;

    /** Service whose database write throws. */
    private int $brokenWrite = 0;

    protected function setUp(): void
    {
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__activity_log'] = [];
        $this->api = new FakeApi();
        PanelDnsResellerService::$apiFactory = fn () => $this->api;
        PanelDnsResellerService::$usagePause = function (): void { $this->pauses++; };
    }

    protected function tearDown(): void
    {
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        PanelDnsResellerService::$apiFactory = null;
        PanelDnsResellerService::$usagePause = null;
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    /** A joined tblhosting + tblproducts row, keyed as the query filters and selects. */
    private static function svc(int $id, string $paneldnsId, array $over = []): array
    {
        return $over + [
            'id' => $id, 'service_id' => $id, 'paneldns_id' => $paneldnsId, 'report_usage' => 'on', 'overages' => '',
            'tblhosting.server' => 1, 'tblhosting.domainstatus' => 'Active', 'tblproducts.servertype' => 'paneldnsreseller',
        ];
    }

    private function services(array $rows): void
    {
        $this->rows = $rows;
        Capsule::$handler = function (FakeQuery $q, string $op, $arg) {
            if ($q->baseTable() !== 'tblhosting') return null;
            if ($op === 'get') {
                $rows = array_filter($this->rows, static function (array $row) use ($q): bool {
                    foreach ($q->wheres as [$col, $o, $v]) {
                        if ($o === 'in' ? !in_array($row[$col], $v, true) : $row[$col] !== $v) return false;
                    }
                    return true;
                });
                return array_map(static fn (array $row) => (object) $row, $rows);
            }
            if ($op === 'update') {
                if ($q->whereValue('id') === $this->brokenWrite) throw new RuntimeException('Deadlock found');
                $this->written[(int) $q->whereValue('id')] = $arg;
                return 1;
            }
            return null;
        };
    }

    private static function summary(int $zones, int $records): array
    {
        return ['usage' => ['zones' => $zones, 'records' => $records], 'limits' => ['zones' => 10, 'records' => null]];
    }

    /** @param array<int, array|int> $answers sub-client id => summary data, an HTTP error status, or 0 for a connection failure */
    private function update(array $answers): void
    {
        foreach ($answers as $id => $a) {
            $this->api->on('GET', "/api/v1/sub-clients/{$id}/summary", match (true) {
                is_array($a) => FakeApi::json(200, ['ok' => true, 'data' => $a]),
                $a === 0     => ['curl_error' => 'Failed to connect', 'curl_errno' => 7] + FakeApi::json(0, ''),
                default      => FakeApi::json($a, ['message' => 'no']),
            });
        }
        // What WHMCS sends: server details, no service.
        PanelDnsResellerService::usageUpdate(['serverid' => 1, 'serverhostname' => 'paneldns.test', 'serversecure' => true, 'serveraccesshash' => 'k']);
    }

    private function requestCount(): int
    {
        return count($this->api->calls);
    }

    /** The usage columns written to a service, or null when it was not touched. */
    private function usage(int $id): ?array
    {
        $out = $this->written[$id] ?? null;
        unset($out['lastupdate']);
        return $out;
    }

    private function lastUpdate(int $id): string
    {
        return (string) ($this->written[$id]['lastupdate'] ?? '');
    }

    private function log(): string
    {
        return implode("\n", $GLOBALS['__activity_log']);
    }

    // ── USAGE-SRV-01 ─────────────────────────────────────────────────────────

    public function test_every_opted_in_service_on_the_server_is_written_legacy_names_included(): void
    {
        $this->services([
            self::svc(1, '11'),
            self::svc(2, '12', ['tblproducts.servertype' => 'paneldns-reseller', 'tblhosting.domainstatus' => 'Suspended']),
            self::svc(3, '13', ['tblproducts.servertype' => 'paneldns_reseller']),
        ]);
        $this->update([11 => self::summary(3, 7), 12 => self::summary(0, 0), 13 => self::summary(5, 1)]);

        $this->assertSame(['diskusage' => 3, 'disklimit' => 10, 'bwusage' => 7, 'bwlimit' => 0], $this->usage(1));
        $this->assertSame(['diskusage' => 0, 'disklimit' => 10, 'bwusage' => 0, 'bwlimit' => 0], $this->usage(2), 'a real 0 is written');
        $this->assertSame(['diskusage' => 5, 'disklimit' => 10, 'bwusage' => 1, 'bwlimit' => 0], $this->usage(3));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $this->lastUpdate(1));
    }

    public function test_services_out_of_scope_are_neither_called_nor_written(): void
    {
        $this->services([
            self::svc(1, '11', ['tblhosting.server' => 2]),
            self::svc(2, '12', ['tblproducts.servertype' => 'cpanel']),
            self::svc(3, '13', ['tblhosting.domainstatus' => 'Terminated']),
            self::svc(4, '203.0.113.5'),
            self::svc(5, ''),
        ]);
        $this->update([]);

        $this->assertSame(0, $this->requestCount());
        foreach ([1, 2, 3, 4, 5] as $id) $this->assertNull($this->usage($id));
    }

    // ── USAGE-OPTIN-01 ───────────────────────────────────────────────────────

    public function test_nothing_is_called_or_written_unless_the_product_opts_in(): void
    {
        $this->services([self::svc(1, '11', ['report_usage' => '']), self::svc(2, '12', ['report_usage' => null])]);
        $this->update([11 => self::summary(3, 7), 12 => self::summary(3, 7)]);

        $this->assertSame(0, $this->requestCount());
        $this->assertNull($this->usage(1));
        $this->assertNull($this->usage(2));
    }

    public function test_overage_billing_wins_over_the_opt_in(): void
    {
        $this->services([self::svc(1, '11', ['overages' => '1,MB,MB']), self::svc(2, '12')]);
        $this->update([11 => self::summary(3, 7), 12 => self::summary(4, 8)]);

        $this->assertNull($this->usage(1));
        $this->assertSame(4, $this->usage(2)['diskusage']);
        $this->assertStringContainsString('1 service(s) skipped: overage billing', $this->log());
    }

    /** @dataProvider overageValues */
    public function test_only_an_empty_overage_setting_counts_as_off(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, PanelDnsResellerService::usageWanted((object) ['report_usage' => 'on', 'overages' => $value]));
    }

    public static function overageValues(): array
    {
        return ['empty' => ['', true], 'on' => ['1,MB,MB', false], 'legacy 0, which WHMCS bills' => ['0', false], 'unknown' => [null, false]];
    }

    public function test_the_option_is_configoption13_and_off_by_default(): void
    {
        $opts = paneldnsreseller_ConfigOptions();
        $this->assertSame('Report Counts as Disk/Bandwidth Usage', array_keys($opts)[12] ?? null);
        $this->assertSame('yesno', $opts['Report Counts as Disk/Bandwidth Usage']['Type']);
        $this->assertSame('no', $opts['Report Counts as Disk/Bandwidth Usage']['Default']);
    }

    // ── Failures ─────────────────────────────────────────────────────────────

    public function test_a_failed_or_empty_reading_writes_nothing_and_the_rest_continue(): void
    {
        $this->services([self::svc(1, '11'), self::svc(2, '12'), self::svc(3, '13')]);
        $this->update([11 => 500, 12 => ['usage' => []], 13 => self::summary(5, 1)]);

        $this->assertNull($this->usage(1));
        $this->assertNull($this->usage(2), 'no reading is not a reading of 0');
        $this->assertSame(5, $this->usage(3)['diskusage']);
        $this->assertStringContainsString('1 service(s) updated, 2 failed', $this->log());
    }

    /** @dataProvider stoppingAnswers */
    public function test_a_rate_limit_or_refused_key_stops_the_run(int $status): void
    {
        $this->services([self::svc(1, '11'), self::svc(2, '12')]);
        $this->update([11 => $status, 12 => self::summary(5, 1)]);

        $this->assertSame(1, $this->requestCount());
        $this->assertNull($this->usage(2));
        $this->assertStringContainsString("HTTP {$status}", $this->log());
    }

    public static function stoppingAnswers(): array
    {
        return [[401], [403], [429]];
    }

    public function test_an_unreachable_server_is_given_up_after_three_calls(): void
    {
        $this->services([self::svc(1, '11'), self::svc(2, '12'), self::svc(3, '13'), self::svc(4, '14')]);
        $this->update([11 => 0, 12 => 0, 13 => 0, 14 => self::summary(5, 1)]);

        $this->assertSame(3, $this->requestCount());
        $this->assertNull($this->usage(4));
    }

    public function test_a_database_error_is_logged_by_class_and_never_thrown(): void
    {
        Capsule::$handler = static function (): never { throw new RuntimeException('SQLSTATE[28000] (password: hunter2)'); };
        $this->update([]);

        $this->assertStringContainsString('failed (RuntimeException)', $this->log());
        $this->assertStringNotContainsString('hunter2', $this->log());
    }

    public function test_a_failed_write_does_not_stop_the_rest_and_calls_are_paced(): void
    {
        $this->services([self::svc(1, '11'), self::svc(2, '12'), self::svc(3, '13')]);
        $this->brokenWrite = 1;
        $this->update([11 => self::summary(1, 1), 12 => self::summary(2, 2), 13 => self::summary(3, 3)]);

        $this->assertNull($this->usage(1));
        $this->assertSame(2, $this->usage(2)['diskusage']);
        $this->assertSame(3, $this->usage(3)['diskusage']);
        $this->assertSame(2, $this->pauses, 'a pause between calls, none before the first');
    }

    // ── Pure helpers ─────────────────────────────────────────────────────────

    public function test_columns_leave_out_what_was_not_read(): void
    {
        $f = [PanelDnsResellerService::class, 'usageColumns'];
        $this->assertSame([], $f([]));
        $this->assertSame([], $f(['usage' => ['zones' => null, 'records' => 'n/a']]));
        $this->assertSame(['diskusage' => 2], $f(['usage' => ['zones' => 2], 'limits' => null]), 'an unknown limit is not "unlimited"');
        $this->assertSame(['diskusage' => 2, 'disklimit' => 0], $f(['usage' => ['zones' => 2], 'limits' => ['zones' => null]]));
        $this->assertSame(['bwusage' => 4, 'bwlimit' => 9], $f(['usage' => ['records' => '4'], 'limits' => ['records' => 9]]));
    }

    public function test_a_large_server_is_covered_in_turn(): void
    {
        $rows = array_map(static fn (int $i) => (object) ['service_id' => $i], range(1, 7));
        $this->assertSame($rows, PanelDnsResellerService::usageBatch($rows, 7, 5));

        $seen = [];
        foreach ([100, 101, 102] as $day) {
            $batch = PanelDnsResellerService::usageBatch($rows, 3, $day);
            $this->assertCount(3, $batch);
            foreach ($batch as $row) $seen[$row->service_id] = true;
        }
        $this->assertCount(7, $seen, 'three days of 3 cover 7 services');
    }
}
