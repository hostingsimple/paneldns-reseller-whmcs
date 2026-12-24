<?php

/**
 * METRICS-01 (v1.10.0): the number of domains and DNS records of each service, for WHMCS
 * Usage Billing. https://developers.whmcs.com/provisioning-modules/usage-metrics/
 *
 * This only counts. WHMCS charges nothing until the reseller switches a metric on for a
 * product and gives it a price (https://docs.whmcs.com/9-1/products/configuration-options/usage-billing/).
 *
 * A count that could not be read in full is not reported, and never as 0: a metric without
 * usage keeps what WHMCS has. A real 0 is reported.
 *
 * Loaded by paneldnsreseller_MetricProvider() only: the interface exists from WHMCS 7.9.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

use WHMCS\UsageBilling\Contracts\Metrics\MetricInterface;
use WHMCS\UsageBilling\Contracts\Metrics\ProviderInterface;
use WHMCS\UsageBilling\Metrics\Metric;
use WHMCS\UsageBilling\Metrics\Units\Accounts;
use WHMCS\UsageBilling\Metrics\Usage;

final class PanelDnsResellerMetrics implements ProviderInterface
{
    const DOMAINS = 'dns_domains';
    const RECORDS = 'dns_records';

    /** @param array $params the server's details; one provider per WHMCS server */
    public function __construct(private array $params) {}

    /** Asked for often, and for every server: no API call here. */
    public function metrics()
    {
        return [
            // Accounts is WHMCS's unit for a whole number with a name of its own.
            new Metric(self::DOMAINS, 'DNS Domains', MetricInterface::TYPE_SNAPSHOT, new Accounts('Domains')),
            new Metric(self::RECORDS, 'DNS Records', MetricInterface::TYPE_SNAPSHOT, new Accounts('Records')),
        ];
    }

    /**
     * The counts of the services on this server, by username: that is the field this module
     * names in ListAccountsUniqueIdentifierField, "for use with Server Sync and Usage Metrics"
     * (https://developers.whmcs.com/provisioning-modules/meta-data-params/). Never by domain,
     * which the customer types. A username two services share is left out: it could bill one
     * customer for another's.
     *
     * One API call per service, with the pace and the limits of UsageUpdate (USAGE-SRV-01):
     * with more services than fit in one run, the next runs do the rest.
     */
    public function usage()
    {
        $out = [];
        try {
            $rows    = $this->services();
            $tenants = self::tenants($rows);
            // Nothing can be billed without a name, so do not ask for those.
            $batch   = PanelDnsResellerService::usageBatch(array_values(array_intersect_key($rows, $tenants)), PanelDnsResellerService::USAGE_MAX_PER_RUN, intdiv(time(), 43200));
            if ($batch === []) return [];
            $api  = PanelDnsResellerService::apiFor($this->params);
            $down = 0;
            foreach ($batch as $i => $row) {
                if ($i > 0) PanelDnsResellerService::usagePause();
                [$counts, $status] = self::counts($api, $row);
                if ($counts === null) {
                    if (in_array($status, [401, 403, 429], true)) break;
                    if (($status === 0 || $status >= 500) && ++$down >= PanelDnsResellerService::USAGE_MAX_UNREACHABLE) break;
                    continue;
                }
                $down = 0;
                $out[$tenants[(int) $row->service_id]] = $this->withCounts($counts);
            }
        } catch (\Throwable $e) {
            $this->log($e); // what was read so far is right
        }
        return $out;
    }

    /** One service, when staff refresh it or an invoice is made. */
    public function tenantUsage($tenant)
    {
        try {
            $rows  = $this->services();
            $found = is_scalar($tenant) ? array_search(strtolower(trim((string) $tenant)), array_map('strtolower', self::tenants($rows)), true) : false;
            if ($found !== false) {
                [$counts] = self::counts(PanelDnsResellerService::apiFor($this->params), $rows[$found]);
                if ($counts !== null) return $this->withCounts($counts);
            }
        } catch (\Throwable $e) {
            $this->log($e);
        }
        return $this->metrics();
    }

    /** @return array<int, object> live services of this module on this server that have an account */
    private function services(): array
    {
        $serverId = (int) ($this->params['serverid'] ?? 0);
        if ($serverId <= 0) return [];
        $rows = \WHMCS\Database\Capsule::table('tblhosting')
            ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
            ->where('tblhosting.server', $serverId)
            ->whereIn('tblproducts.servertype', PanelDnsResellerHooks::SERVERTYPES)
            ->whereIn('tblhosting.domainstatus', ['Active', 'Suspended'])
            ->select(['tblhosting.id as service_id', 'tblhosting.dedicatedip as paneldns_id', 'tblhosting.username as service_username'])
            ->orderBy('tblhosting.id', 'asc')
            ->get()
            ->all();
        $out = [];
        foreach ($rows as $row) {
            if (PanelDnsResellerHooks::parseId($row->paneldns_id ?? null) !== null) $out[(int) $row->service_id] = $row;
        }
        return $out;
    }

    /**
     * The username of each service, without empty ones and those of more than one service.
     *
     * @param array<int, object> $rows
     * @return array<int, string>
     */
    private static function tenants(array $rows): array
    {
        $names = array_filter(array_map(static fn (object $row): string => trim((string) ($row->service_username ?? '')), $rows), static fn (string $n): bool => $n !== '');
        $times = array_count_values(array_map('strtolower', $names));
        return array_filter($names, static fn (string $n): bool => $times[strtolower($n)] === 1);
    }

    /** @return array{0:?array{domains:int, records:int}, 1:int} null unless both were read */
    private static function counts(PanelDnsResellerApi $api, object $row): array
    {
        $resp   = $api->subClientSummary((int) PanelDnsResellerHooks::parseId($row->paneldns_id));
        $usage  = $resp['ok'] && is_array($resp['data']['usage'] ?? null) ? $resp['data']['usage'] : [];
        $number = static fn ($v): ?int => (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v >= 0 ? (int) $v : null;
        $domains = $number($usage['zones'] ?? null);
        $records = $number($usage['records'] ?? null);
        return [$domains !== null && $records !== null ? compact('domains', 'records') : null, (int) ($resp['status'] ?? 0)];
    }

    /** @param array{domains:int, records:int} $counts */
    private function withCounts(array $counts): array
    {
        [$domains, $records] = $this->metrics();
        return [$domains->withUsage(new Usage($counts['domains'])), $records->withUsage(new Usage($counts['records']))];
    }

    private function log(\Throwable $e): void
    {
        // Class only: the message may carry SQL or a hostname.
        if (function_exists('logModuleCall')) logModuleCall('paneldnsreseller', 'metrics', ['serverid' => (int) ($this->params['serverid'] ?? 0)], get_class($e), '');
    }
}
