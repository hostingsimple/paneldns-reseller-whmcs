<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

require_once __DIR__ . '/Support/UsageBilling.php';

/**
 * METRICS-01 (v1.10.0): domains and records of each service for WHMCS Usage Billing. A count
 * can become a line on an invoice, so what was not read is not reported.
 *
 * @covers \PanelDnsResellerMetrics
 */
final class MetricsTest extends TestCase
{
    private FakeApi $api;
    /** @var list<array> */
    private array $rows;
    private int $pauses = 0;

    protected function setUp(): void
    {
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__module_log'] = [];
        $this->api = new FakeApi();
        PanelDnsResellerService::$apiFactory = fn () => $this->api;
        PanelDnsResellerService::$usagePause = function (): void { $this->pauses++; };
        $this->rows = [self::svc(1, '11', 'one.test'), self::svc(2, '12', 'Two.test')];
        Capsule::$handler = function (FakeQuery $q, string $op) {
            if ($q->baseTable() !== 'tblhosting' || $op !== 'get') return null;
            return array_values(array_map(static fn (array $r) => (object) $r, array_filter($this->rows, static function (array $row) use ($q): bool {
                foreach ($q->wheres as [$col, $o, $v]) {
                    if ($o === 'in' ? !in_array($row[$col], $v, true) : $row[$col] !== $v) return false;
                }
                return true;
            })));
        };
        $this->counts(11, ['zones' => 3, 'records' => 40]);
        $this->counts(12, ['zones' => 0, 'records' => 0]);
    }

    protected function tearDown(): void
    {
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        PanelDnsResellerService::$apiFactory = PanelDnsResellerService::$usagePause = null;
    }

    private static function svc(int $id, string $account, string $domain, array $over = []): array
    {
        return $over + ['service_id' => $id, 'paneldns_id' => $account, 'service_domain' => $domain, 'service_username' => $account,
            'tblhosting.server' => 1, 'tblhosting.domainstatus' => 'Active', 'tblproducts.servertype' => 'paneldnsreseller'];
    }

    private function counts(int $account, $usage, int $status = 200): void
    {
        $this->api->on('GET', "/api/v1/sub-clients/{$account}/summary", FakeApi::json($status, $status === 200 ? ['ok' => true, 'data' => ['usage' => $usage]] : ['ok' => false, 'error' => 'x']));
    }

    private static function provider(array $params = ['serverid' => 1])
    {
        return paneldnsreseller_MetricProvider($params);
    }

    /** @return array<string, array{0:?int,1:?int}> tenant => domains and records; null = not reported */
    private static function read(array $usage): array
    {
        return array_map(static fn (array $metrics): array => array_map(static fn ($m) => $m->usage?->value, $metrics), $usage);
    }

    public function test_the_metrics_are_named_without_asking_paneldns(): void
    {
        $p = self::provider([]);
        $this->assertInstanceOf(\WHMCS\UsageBilling\Contracts\Metrics\ProviderInterface::class, $p);
        $this->assertSame([['dns_domains', 'snapshot', 'Domains'], ['dns_records', 'snapshot', 'Records']],
            array_map(static fn ($m) => [$m->systemName, $m->type, $m->units->label], $p->metrics()));
        $this->assertSame([], $p->usage());
        $this->assertSame([], $this->api->calls);
    }

    public function test_each_service_is_reported_once_by_the_field_whmcs_matches(): void
    {
        $this->assertSame('username', paneldnsreseller_MetaData()['ListAccountsUniqueIdentifierField']);
        $this->assertSame([11 => [3, 40], 12 => [0, 0]], self::read(self::provider()->usage()), 'a real 0 is a count');
        $this->assertCount(2, $this->api->calls);
        $this->assertSame(1, $this->pauses);
    }

    public function test_only_live_services_of_this_module_on_this_server_with_an_account(): void
    {
        $this->rows = [
            self::svc(1, '11', 'a.test', ['tblhosting.server' => 2]), self::svc(2, '11', 'b.test', ['tblproducts.servertype' => 'cpanel']),
            self::svc(3, '11', 'c.test', ['tblhosting.domainstatus' => 'Terminated']), self::svc(4, '192.0.2.1', 'd.test'), self::svc(5, '', 'e.test'),
        ];
        $this->assertSame([], self::provider()->usage());
        $this->assertSame([], $this->api->calls);
    }

    /** @dataProvider unread */
    public function test_a_count_that_was_not_read_is_not_reported_as_zero($usage, int $status = 200): void
    {
        $this->counts(11, $usage, $status);
        $this->assertSame([12 => [0, 0]], self::read(self::provider()->usage()));
        $this->assertSame([null, null], self::read([self::provider()->tenantUsage('11')])[0]);
    }

    public static function unread(): array
    {
        return [
            'one of the two' => [['zones' => 3]], 'null' => [['zones' => null, 'records' => 4]], 'text' => [['zones' => 'many', 'records' => 4]],
            'negative' => [['zones' => -1, 'records' => 4]], 'nothing' => [null], 'gone' => [[], 404], 'down' => [[], 502],
        ];
    }

    public function test_it_stops_when_paneldns_refuses_or_is_busy(): void
    {
        foreach ([401, 403, 429] as $status) {
            PanelDnsResellerApi::resetRateLimitState();
            $this->rows = [self::svc(1, '11', 'one.test')];
            for ($i = 2; $i < 30; $i++) $this->rows[] = self::svc($i, (string) (10 + $i), "d{$i}.test");
            for ($i = 11; $i < 40; $i++) $this->counts($i, [], $status);
            $this->api->calls = [];
            $this->assertSame([], self::provider()->usage());
            $this->assertCount(1, $this->api->calls);
        }
        for ($i = 11; $i < 40; $i++) $this->counts($i, [], 502);
        PanelDnsResellerApi::resetRateLimitState();
        $this->api->calls = [];
        $this->assertSame([], self::provider()->usage());
        $this->assertCount(PanelDnsResellerService::USAGE_MAX_UNREACHABLE, $this->api->calls);
    }

    public function test_a_username_two_services_share_bills_neither_for_the_other(): void
    {
        $this->rows[] = self::svc(3, '13', 'three.test', ['service_username' => 'Shop']);
        $this->rows[] = self::svc(4, '14', 'four.test', ['service_username' => ' shop']);
        $this->rows[] = self::svc(5, '15', 'five.test', ['service_username' => '']);
        $this->assertSame([11 => [3, 40], 12 => [0, 0]], self::read(self::provider()->usage()));
        $this->assertCount(2, $this->api->calls, 'nothing is asked for a service that cannot be reported');
        foreach (['shop', ''] as $tenant) $this->assertSame([null, null], self::read([self::provider()->tenantUsage($tenant)])[0]);
        $this->assertCount(2, $this->api->calls);
    }

    public function test_the_domain_the_customer_typed_is_never_used(): void
    {
        $this->rows[1]['service_domain'] = '11';
        $this->assertSame([11 => [3, 40], 12 => [0, 0]], self::read(self::provider()->usage()));
        $this->assertSame([null, null], self::read([self::provider()->tenantUsage('one.test')])[0]);
    }

    public function test_one_service_is_read_alone(): void
    {
        $this->rows[0]['service_username'] = 'One';
        $this->assertSame([3, 40], self::read([self::provider()->tenantUsage('one')])[0]);
        $this->assertCount(1, $this->api->calls);
        $this->assertSame([null, null], self::read([self::provider()->tenantUsage('other')])[0]);
        $this->assertCount(1, $this->api->calls);
    }

    public function test_a_failure_inside_never_reaches_whmcs(): void
    {
        Capsule::$handler = static function (): never { throw new \RuntimeException('SELECT secret'); };
        $this->assertSame([], self::provider()->usage());
        $this->assertSame([null, null], self::read([self::provider()->tenantUsage('11')])[0]);
        $this->assertStringNotContainsString('secret', (string) json_encode($GLOBALS['__module_log']));
    }
}
