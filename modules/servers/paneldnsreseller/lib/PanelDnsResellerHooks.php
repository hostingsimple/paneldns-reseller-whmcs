<?php

/**
 * PanelDnsResellerHooks — static helper methods for WHMCS hook callbacks.
 *
 * Separated from the main service class so hooks.php stays thin and all
 * database/API logic is testable in isolation.
 *
 * WHMCS hook variable conventions (verified against developers.whmcs.com):
 *   - AfterRegistrarRegistration ("Executes after a successful domain register
 *     command"): variables nested under $vars['params'] (registrar module params):
 *     'userid' (the client who owns the domain), 'domainid', 'sld', 'tld'. Many
 *     registrars also expose a convenience 'domainname' = full domain.
 *   - DomainTransferCompleted ("Executes when a domain transfer is set to completed
 *     by the domain sync cron"): TOP LEVEL — 'domainId', 'domain', 'registrar'… No
 *     user id; the owner is read from tbldomains by id.
 *   - AfterRegistrarTransfer is NOT used (ZONE-OWN-04, v1.9.5): it "Executes upon
 *     completion of the registrar module function. Will execute regardless of success
 *     state" — i.e. when a transfer is submitted, even a failed one, for a domain the
 *     client may not own.
 *   - DomainDelete: variables at TOP LEVEL — 'userid', 'domainid'. No domain
 *     name is passed, so it is resolved from tbldomains by id.
 *   - AddonActivated / AddonUnsuspended / AddonSuspended / AddonTerminated /
 *     AddonCancelled: TOP LEVEL — 'id' (tblhostingaddons.id), 'userid', 'serviceid',
 *     'addonid'. No addon name; resolved from tbladdons.
 *     https://developers.whmcs.com/hooks-reference/addon/
 *   - No invoice hook (PAY-02, v1.9.5). onInvoicePaid() and its InvoicePaymentSuccess
 *     hook (a name WHMCS does not have) were removed: on any payment they re-activated
 *     every suspended service of the client. WHMCS's own Enable Unsuspension calls
 *     UnsuspendAccount for services it suspended for non-payment. See hooks.php.
 *
 * Module config options (defined in paneldnsreseller_ConfigOptions) are stored
 * per-product in tblproducts.configoptionN by definition order, NOT in the
 * Configurable Options tables. For yesno options the stored value is 'on' / ''.
 * Definition order at time of writing:
 *   1 Domain Limit                          configoption1
 *   2 Max Records Per Domain                configoption2
 *   3 Send Welcome Email                  configoption3
 *   4 NS1 Hostname                        configoption4
 *   5 NS2 Hostname                        configoption5
 *   6 NS3 Hostname                        configoption6
 *   7 NS4 Hostname                        configoption7
 *   8 SOA Email                           configoption8
 *   9 Add New Domains Automatically    configoption9
 *  10 Remove Expired Domains Automatically   configoption10
 *  11 Termination Grace Period (Days)     configoption11
 *  12 Allow Domains Not in This Account   configoption12 (ZONE-OWN-02, v1.9.5)
 *  13 Report Counts as Disk/Bandwidth Usage         configoption13 (USAGE-OPTIN-01, v1.10.0)
 *  14 DNS Server ID                                 configoption14 (ZONE-SERVER-01, v1.10.0)
 *  15 Records for New Domains                       configoption15 (DEFAULT-RECORDS-01, v1.10.0)
 *
 * MODULE-NAME-01 (v1.9.3): every query filters on tblproducts.servertype IN SERVERTYPES.
 * Up to 1.9.2 they filtered on 'paneldns_reseller', a name no product carried (WHMCS
 * stores the folder name, then 'paneldns-reseller'), so none of these hooks ever acted.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

require_once __DIR__ . '/PanelDnsApi.php';
require_once __DIR__ . '/DriftSync.php'; // ID-STRICT-01: parseId()

class PanelDnsResellerHooks
{
    /** WHMCS module name (the folder name) — tblproducts.servertype. */
    const MODULE = 'paneldnsreseller';

    /**
     * Every servertype that belongs to this module: the name plus the pre-1.9.3
     * spellings (PanelDnsResellerMigration::LEGACY_NAMES), so a hook still finds its
     * services before the migration has run. Never a platform-module name.
     */
    const SERVERTYPES = ['paneldnsreseller', 'paneldns-reseller', 'paneldns_reseller'];

    /**
     * @internal test seam — when set, called with the joined server row instead of
     * building a real API client (which also runs the DNS-based SSRF pre-flight).
     * @var null|\Closure
     */
    public static $apiFactory = null;

    /**
     * WHMCS domain statuses (tbldomains.status) in which the domain is not, or is no
     * longer, the client's.
     */
    const DOMAIN_ENDED_STATUSES = ['Cancelled', 'Fraud', 'Transferred Away', 'Expired'];

    /**
     * ZONE-OWN-04: AfterRegistrarRegistration — the registrar has just registered the
     * domain for this client.
     */
    public static function onDomainRegistered(array $vars): void
    {
        $p = is_array($vars['params'] ?? null) ? $vars['params'] : [];
        $domain = trim((string) ($p['domainname'] ?? ''));
        if ($domain === '') {
            $sld = rtrim(trim((string) ($p['sld'] ?? '')), '.');
            $tld = ltrim(trim((string) ($p['tld'] ?? '')), '.'); // with or without its dot
            $domain = ($sld !== '' && $tld !== '') ? $sld . '.' . $tld : '';
        }
        self::onDomainEvent((int) ($p['userid'] ?? 0), $domain, 'create');
    }

    /**
     * ZONE-OWN-04: DomainTransferCompleted — WHMCS's domain sync cron has seen the
     * transfer complete. The hook passes no user id; the owner comes from tbldomains.
     */
    public static function onDomainTransferCompleted(array $vars): void
    {
        $domainId = (int) ($vars['domainId'] ?? $vars['domainid'] ?? 0);
        if ($domainId <= 0) return;

        try {
            $row = \WHMCS\Database\Capsule::table('tbldomains')
                ->where('id', $domainId)
                ->select(['userid', 'domain'])
                ->first();
        } catch (\Throwable $e) {
            logActivity('PanelDNS domain transfer hook error (' . get_class($e) . ')');
            return;
        }
        if (!$row) return;

        $domain = strtolower(trim((string) $row->domain));
        $hooked = strtolower(trim((string) ($vars['domain'] ?? '')));
        if ($hooked !== '' && $hooked !== $domain) return; // not the domain the hook reported

        self::onDomainEvent((int) $row->userid, $domain, 'create', true);
    }

    /**
     * ZONE-OWN-01/04: the statuses of this client's tbldomains rows for exactly this
     * domain (lower-cased; an IDN also matches its Unicode spelling). Throws on a DB
     * error — callers refuse rather than guess.
     *
     * @return string[]
     */
    public static function clientDomainStatuses(int $userId, string $domain): array
    {
        $domain = strtolower(trim($domain));
        if ($userId <= 0 || $domain === '') return [];

        $names = self::domainNames($domain);

        $rows = \WHMCS\Database\Capsule::table('tbldomains')
            ->where('userid', $userId)
            ->whereIn('domain', $names)
            ->select(['domain', 'status'])
            ->get();

        $statuses = [];
        foreach ($rows as $row) {
            // Exact match here too: MySQL's default collations also equate case and
            // trailing spaces.
            if (in_array(mb_strtolower((string) $row->domain), $names, true)) {
                $statuses[] = (string) $row->status;
            }
        }
        return $statuses;
    }

    /**
     * NS-CHANGE-01 (v1.10.0): the id of this client's own Active WHMCS domain with exactly
     * this name, or null (none, or more than one). The same rule as clientDomainStatuses();
     * throws on a DB error, so callers refuse rather than guess.
     */
    public static function clientDomainId(int $userId, string $domain): ?int
    {
        $domain = strtolower(trim($domain));
        if ($userId <= 0 || $domain === '') return null;

        $names = self::domainNames($domain);
        $ids   = [];
        foreach (\WHMCS\Database\Capsule::table('tbldomains')
            ->where('userid', $userId)
            ->where('status', 'Active')
            ->whereIn('domain', $names)
            ->select(['id', 'userid', 'domain', 'status'])
            ->get() as $row) {
            if ((int) ($row->userid ?? 0) === $userId && ($row->status ?? '') === 'Active'
                && in_array(mb_strtolower((string) ($row->domain ?? '')), $names, true)) {
                $ids[] = (int) ($row->id ?? 0);
            }
        }
        return count($ids) === 1 && $ids[0] > 0 ? $ids[0] : null;
    }

    /**
     * ZONE-OWN-04: the domain is (or has just become) the client's: a tbldomains row of
     * theirs in a live status. Pending Transfer counts only when the caller is the
     * transfer-completed hook, which is WHMCS saying the transfer is done.
     */
    private static function domainIsTheClients(int $userId, string $domain, bool $transferCompleted): bool
    {
        $refused = $transferCompleted
            ? self::DOMAIN_ENDED_STATUSES
            : array_merge(self::DOMAIN_ENDED_STATUSES, ['Pending Transfer']);
        foreach (self::clientDomainStatuses($userId, $domain) as $status) {
            if (!in_array($status, $refused, true)) return true;
        }
        return false;
    }

    /**
     * DOMAIN-01/02: handle domain create/delete events.
     *
     * Finds the client's active paneldnsreseller service, checks the relevant
     * per-product config option, and creates or deletes the matching DNS zone.
     *
     * ZONE-OWN-04 (v1.9.5): 'create' first checks that the domain is on this client's
     * own WHMCS account. Up to 1.9.4 it was also run from AfterRegistrarTransfer, which
     * fires when a transfer is SUBMITTED (successful or not), so ordering a transfer of
     * someone else's domain created its zone under the orderer's sub-client.
     *
     * @param int    $userId WHMCS client id
     * @param string $domain Full domain name (e.g. example.com)
     * @param string $action 'create' or 'delete'
     * @param bool   $transferCompleted 'create' from DomainTransferCompleted
     */
    public static function onDomainEvent(int $userId, string $domain, string $action, bool $transferCompleted = false): void
    {
        $domain = strtolower(trim($domain));
        if ($userId <= 0 || $domain === '') {
            return;
        }

        try {
            // The client's active paneldnsreseller services, with the two
            // domain-automation config options from the product row.
            $services = \WHMCS\Database\Capsule::table('tblhosting')
                ->join('tblservers', 'tblhosting.server', '=', 'tblservers.id')
                ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
                ->where('tblhosting.userid', $userId)
                ->where('tblhosting.domainstatus', 'Active')
                ->whereIn('tblproducts.servertype', self::SERVERTYPES)
                ->select([
                    'tblhosting.id as service_id',
                    'tblhosting.orderid as order_id',
                    'tblhosting.dedicatedip as sub_client_id',
                    'tblservers.hostname as server_hostname',
                    'tblservers.accesshash as server_key',
                    'tblservers.secure as server_secure',
                    'tblservers.port as server_port',
                    'tblproducts.configoption9 as auto_create',
                    'tblproducts.configoption10 as auto_delete',
                    'tblproducts.configoption14 as dns_server_id',
                    'tblproducts.configoption15 as default_records',
                ])
                ->orderBy('tblhosting.id')
                ->get();

            $service = self::serviceForDomain($services->all(), $userId, $domain, $action);
            if (!$service) {
                return;
            }
            $subClientId = (int) self::parseId($service->sub_client_id); // serviceForDomain() kept only ids

            if ($action === 'create' && !self::domainIsTheClients($userId, $domain, $transferCompleted)) {
                logActivity("PanelDNS: auto-create zone {$domain} skipped for client #{$userId}"
                    . ' — not a domain on their account (or its transfer has not completed).');
                return;
            }

            $api = self::apiForServer($service);

            if ($action === 'create') {
                $resp = self::createZone($api, $domain, $subClientId, [
                    'dns_server_id'   => $service->dns_server_id ?? '',
                    'default_records' => $service->default_records ?? '',
                    'service_id'      => (int) $service->service_id,
                    'user_id'         => $userId,
                ]);
                if (!($resp['ok'] ?? false)) {
                    // FIX-M20: cap API error strings in logActivity to prevent log injection.
                    logActivity("PanelDNS: auto-create zone {$domain} for sub-client {$subClientId} failed: " . substr((string) ($resp['error'] ?? 'unknown'), 0, 200));
                }
                return;
            }

            // delete: locate the zone by exact name + sub-client, then delete it.
            // PAGING-01: `name` is an exact-match filter on current PanelDNS; an older
            // server ignores it and lists the sub-client's zones 50 at a time, so the
            // pages are followed and the exact-match check below still decides.
            $zones = $api->getAllPages('/api/v1/zones', ['name' => $domain, 'sub_client_id' => $subClientId], 20);
            foreach ($zones['data'] as $zone) {
                if (strtolower((string) ($zone['name'] ?? '')) === $domain
                    && (int) ($zone['sub_client_id'] ?? 0) === $subClientId) {
                    $del = $api->delete('/api/v1/zones/' . (int) ($zone['id'] ?? 0));
                    if (!($del['ok'] ?? false)) {
                        logActivity("PanelDNS: auto-delete zone {$domain} for sub-client {$subClientId} failed: " . substr((string) ($del['error'] ?? 'unknown'), 0, 200));
                    }
                    break;
                }
            }
        } catch (\Throwable $e) {
            // SEC-L06: log class only — exception messages may contain PII or SQL fragments.
            logActivity('PanelDNS domain hook error (' . get_class($e) . ')');
        }
    }

    /**
     * ZONE-SERVER-01 / DEFAULT-RECORDS-01 (v1.10.0): every zone this module creates goes
     * through here: the client area, a registered or transferred domain, a new order.
     *
     * PanelDNS puts a new zone on the organisation's default DNS server; the product's "DNS
     * Server ID" overrides that. A zone that comes back with provider_id null is on no DNS
     * server: it is saved but nothing answers for it, so staff are told and the caller
     * shows the customer "not live yet" (zoneIsLive()). Up to 1.9.9 the module neither sent
     * a server nor looked, so such a zone was reported as created and stayed dead.
     *
     * @param array{dns_server_id?:mixed, default_records?:mixed, service_id?:int, user_id?:int} $opts
     * @return array the API response of POST /api/v1/zones
     */
    public static function createZone(PanelDnsResellerApi $api, string $domain, int $subClientId, array $opts): array
    {
        $serviceId = (int) ($opts['service_id'] ?? 0);
        $userId    = (int) ($opts['user_id'] ?? 0);

        $wanted = trim((string) ($opts['dns_server_id'] ?? ''));
        $server = self::parseId($wanted);
        if ($wanted !== '' && $server === null) {
            logActivity('PanelDNS: the product of service #' . $serviceId . ' has a "DNS Server ID" that is not a number.'
                . ' The default DNS server is used instead.', $userId);
        }

        $resp = $api->createZone($domain, $subClientId, ['provider_id' => $server]);
        if (!($resp['ok'] ?? false)) {
            if ($server !== null && (int) ($resp['status'] ?? 0) === 404) {
                logActivity("PanelDNS: {$domain} was not added for service #{$serviceId}: the product's \"DNS Server ID\""
                    . " ({$server}) is not a DNS server this PanelDNS organisation can use.", $userId);
            }
            return $resp;
        }

        // CREATE-WARN-01 (v1.10.0): a 201 can say that records of the PanelDNS zone template
        // were refused. Up to 1.9.9 nobody heard about it.
        $warnings = self::createWarnings($resp);
        if ($warnings !== []) {
            logActivity("PanelDNS: {$domain} (service #{$serviceId}) was added, with a warning: "
                . substr(implode(' ', $warnings), 0, 600), $userId);
        }

        if (!self::zoneIsLive($resp)) {
            logActivity("PanelDNS: {$domain} (service #{$serviceId}) was added but is on no DNS server, so it does not"
                . ' answer yet. Set a default DNS server in PanelDNS (or a "DNS Server ID" on the product), then put this'
                . " zone on a server in PanelDNS. The product's records for new domains were not added.", $userId);
            return $resp;
        }

        $zoneId = (int) ($resp['data']['id'] ?? 0);
        if ($zoneId > 0) {
            self::addDefaultRecords($api, $zoneId, $domain, (string) ($opts['default_records'] ?? ''), $serviceId, $userId);
        }
        return $resp;
    }

    /**
     * CREATE-WARN-01: the `warnings` list of a created zone (records that were not added).
     * The separate `warning` is "on no DNS server", which zoneIsLive() covers.
     *
     * @return string[]
     */
    public static function createWarnings(array $resp): array
    {
        $body = ($resp['ok'] ?? false) ? json_decode((string) ($resp['raw_body'] ?? ''), true) : null;
        $list = is_array($body) && is_array($body['warnings'] ?? null) ? $body['warnings'] : [];
        return array_values(array_filter(array_map(static fn ($w) => is_string($w) ? trim($w) : '', $list), static fn (string $w) => $w !== ''));
    }

    /** ZONE-SERVER-01: false when a created primary zone is on no DNS server. */
    public static function zoneIsLive(array $resp): bool
    {
        $zone = is_array($resp['data'] ?? null) ? $resp['data'] : [];
        // An older PanelDNS that leaves the field out says nothing either way.
        return !array_key_exists('provider_id', $zone)
            || $zone['provider_id'] !== null
            || ($zone['kind'] ?? 'primary') === 'secondary';
    }

    /** DEFAULT-RECORDS-01: more lines than this are ignored (one API call each). */
    const DEFAULT_RECORDS_MAX = 20;

    /** DEFAULT-RECORDS-01: the types a "Records for New Domains" line can have. */
    const DEFAULT_RECORD_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'CAA'];

    /**
     * DEFAULT-RECORDS-01: the product's "Records for New Domains", one per line:
     *
     *   @ A 203.0.113.10
     *   www CNAME @
     *   @ MX 10 mail.@
     *   @ TXT v=spf1 mx ~all
     *
     * In the value of a CNAME, MX, NS or SRV, `@` (alone or after a dot) is the domain.
     * Blank lines and lines starting with # or ; are skipped.
     *
     * @return array{records: list<array<string,mixed>>, errors: list<string>}
     * @internal public for unit tests.
     */
    public static function parseDefaultRecords(string $text, string $domain): array
    {
        $records = [];
        $errors  = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $i => $line) {
            $line = trim(html_entity_decode($line, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($line === '' || $line[0] === '#' || $line[0] === ';') continue;
            $n = $i + 1;

            $parts = preg_split('/\s+/', $line, 3) ?: [];
            $type  = strtoupper($parts[1] ?? '');
            $value = trim($parts[2] ?? '');
            if ($value === '' || !in_array($type, self::DEFAULT_RECORD_TYPES, true)) {
                $errors[] = "line {$n} is not \"name type value\"";
                continue;
            }
            $record = ['name' => $parts[0], 'type' => $type, 'content' => $value, 'ttl' => 3600];

            if ($type === 'MX' || $type === 'SRV') {
                if (preg_match('/^(\d{1,5})\s+(.+)$/', $value, $m) !== 1 || (int) $m[1] > 65535) {
                    $errors[] = "line {$n} needs a priority before the value";
                    continue;
                }
                $record['priority'] = (int) $m[1];
                $record['content']  = $m[2];
            }
            if (in_array($type, ['CNAME', 'MX', 'NS', 'SRV'], true)) {
                $record['content'] = (string) preg_replace('/(^|[.\s])@$/', '${1}' . $domain, $record['content']);
            } elseif ($type === 'TXT' && preg_match('/^"([^"]*)"$/', $record['content'], $m) === 1) {
                $record['content'] = $m[1];
            }

            if (count($records) >= self::DEFAULT_RECORDS_MAX) {
                $errors[] = 'only the first ' . self::DEFAULT_RECORDS_MAX . ' records are used';
                break;
            }
            $records[] = $record;
        }
        return ['records' => $records, 'errors' => $errors];
    }

    /**
     * DEFAULT-RECORDS-01: add the product's records to a new zone. A record the zone
     * already has (from a PanelDNS template) is fine. Problems go to the Activity Log and
     * never undo the zone.
     */
    private static function addDefaultRecords(PanelDnsResellerApi $api, int $zoneId, string $domain, string $text, int $serviceId, int $userId): void
    {
        if (trim($text) === '') return;

        $parsed   = self::parseDefaultRecords($text, $domain);
        $problems = $parsed['errors'];
        foreach ($parsed['records'] as $r) {
            $resp = $api->post("/api/v1/zones/{$zoneId}/records", $r);
            if ($resp['ok'] ?? false) continue;
            $body = json_decode((string) ($resp['raw_body'] ?? ''), true);
            if (is_array($body) && ($body['reason'] ?? null) === 'duplicate_record') continue;

            $problems[] = $r['name'] . ' ' . $r['type'] . ': ' . substr((string) ($resp['error'] ?? 'unknown error'), 0, 120);
            if (in_array((int) ($resp['status'] ?? 0), [0, 401, 403, 429], true)) {
                $problems[] = 'the rest were not tried';
                break;
            }
        }
        if ($problems !== []) {
            logActivity("PanelDNS: {$domain} (service #{$serviceId}) was added, but not all of the product's \"Records for"
                . ' New Domains" were: ' . substr(implode('; ', $problems), 0, 600), $userId);
        }
    }

    /**
     * MANAGE-DNS-01 (v1.10.0), PANEL-FIRST-01 (v1.11.0): the two addresses for a domain on the
     * client domain page, or null: `portal_url` opens it in the DNS control panel, `url` in
     * the pages in WHMCS ("Quick edit"). Only for an Active domain of this client, and only when it is clear
     * which of their active DNS services it belongs to (the only one, or the one ordered
     * with it). Database only; the page behind it does the checks and the API calls.
     *
     * @return array{portal_url:string, url:string, domain:string, service_id:int}|null
     */
    public static function manageLinkForDomain(int $userId, int $domainId): ?array
    {
        if ($userId <= 0 || $domainId <= 0) return null;

        $row = \WHMCS\Database\Capsule::table('tbldomains')
            ->where('id', $domainId)
            ->where('userid', $userId)
            ->select(['domain', 'status', 'orderid'])
            ->first();
        if (!$row || (string) $row->status !== 'Active') return null;

        $services = \WHMCS\Database\Capsule::table('tblhosting')
            ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
            ->where('tblhosting.userid', $userId)
            ->where('tblhosting.domainstatus', 'Active')
            ->whereIn('tblproducts.servertype', self::SERVERTYPES)
            ->select(['tblhosting.id as service_id', 'tblhosting.orderid as order_id', 'tblhosting.dedicatedip as sub_client_id'])
            ->orderBy('tblhosting.id')
            ->get()
            ->all();

        $service = self::theOneService(
            array_values(array_filter($services, fn (object $s) => self::parseId($s->sub_client_id ?? null) !== null)),
            (int) ($row->orderid ?? 0)
        );
        if ($service === null) return null;

        $domain = strtolower(trim((string) $row->domain));
        $page = static fn (string $action): string => 'clientarea.php?action=productdetails&id=' . (int) $service->service_id
            . '&customAction=' . $action . '&dnsdomain=' . rawurlencode($domain) . '#dns-manager';
        return [
            'portal_url' => $page('portal'),
            'url'        => $page('domain'),
            'domain'     => $domain,
            'service_id' => (int) $service->service_id,
        ];
    }

    /** The only service in $services, or the only one of order $orderId, or null. */
    private static function theOneService(array $services, int $orderId): ?object
    {
        if (count($services) <= 1) return $services[0] ?? null;
        if ($orderId <= 0) return null;
        $same = array_values(array_filter($services, fn (object $s) => (int) ($s->order_id ?? 0) === $orderId));
        return count($same) === 1 ? $same[0] : null;
    }

    /**
     * OWN-DOMAINS-01 (v1.10.0): the client's Active domains, for the "Add" list. The same
     * rule as the ownership check on a create (ZONE-OWN-01), which still runs.
     *
     * @return string[] lower-cased, sorted
     */
    public static function activeDomains(int $userId, int $limit = 200): array
    {
        if ($userId <= 0) return [];
        $rows = \WHMCS\Database\Capsule::table('tbldomains')
            ->where('userid', $userId)
            ->where('status', 'Active')
            ->select(['domain'])
            ->orderBy('domain')
            ->limit($limit)
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $name = strtolower(trim((string) ($row->domain ?? '')));
            if ($name !== '') $out[] = $name;
        }
        return array_values(array_unique($out));
    }

    /**
     * DOMAIN-SVC-01 (v1.9.6): which of the client's active DNS services a domain event
     * acts on, the same rule for create and delete:
     *
     *   - only services with a sub-client and the relevant option ticked (Auto-Create /
     *     Remove Expired Domains Automatically) are candidates;
     *   - one candidate: that one;
     *   - several: the one ordered together with the domain (tblhosting.orderid =
     *     tbldomains.orderid), when exactly one was;
     *   - otherwise none: the event is skipped and logged for the admin.
     *
     * Up to 1.9.5 the query took ->first() with no ordering and no server filter, so a
     * client with DNS services on two PanelDNS servers or reseller orgs got the zone in
     * whichever row MySQL returned, and auto-delete could look in the wrong one.
     *
     * @param array<int,object> $services the client's active services of this module
     */
    private static function serviceForDomain(array $services, int $userId, string $domain, string $action): ?object
    {
        $option = $action === 'create' ? 'auto_create' : 'auto_delete';
        // yesno module config options store 'on' when ticked ('' when not).
        $candidates = array_values(array_filter(
            $services,
            // ID-STRICT-01: only a plain id in Dedicated IP makes a service a candidate.
            fn (object $s) => self::parseId($s->sub_client_id ?? null) !== null && self::isYes($s->{$option} ?? '')
        ));
        if (count($candidates) <= 1) {
            return $candidates[0] ?? null;
        }

        $orderId = (int) \WHMCS\Database\Capsule::table('tbldomains')
            ->where('userid', $userId)
            ->whereIn('domain', self::domainNames($domain))
            ->orderBy('id', 'desc')
            ->value('orderid');
        $sameOrder = self::theOneService($candidates, $orderId);
        if ($sameOrder !== null) {
            return $sameOrder;
        }

        $ids = implode(', ', array_map(fn (object $s) => '#' . (int) $s->service_id, $candidates));
        logActivity("PanelDNS: auto-{$action} zone {$domain} skipped for client #{$userId}: they have several DNS"
            . " services ({$ids}) and none was ordered with this domain. Manage the zone in the right service by hand.");
        return null;
    }

    /** The lower-cased spellings of a domain to match in tbldomains (an IDN also in Unicode). */
    private static function domainNames(string $domain): array
    {
        $domain = strtolower(trim($domain));
        $names = [$domain];
        if (str_contains($domain, 'xn--') && function_exists('idn_to_utf8')) {
            $u = idn_to_utf8($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($u) && $u !== '') $names[] = mb_strtolower($u);
        }
        return array_values(array_unique($names));
    }

    /**
     * ID-STRICT-01 (v1.9.6, ported from paneldns-whmcs 1.1.4): the sub-client id stored in
     * a service's Dedicated IP, or null when the value is not one. Dedicated IP is WHMCS's
     * IP-address field, and `(int) '203.0.113.5'` is 203: the grace cron would delete,
     * ClientEdit rename and domain auto-create add a zone under another customer's
     * sub-client. One rule for every path: PanelDnsResellerDriftSync::parseId().
     */
    public static function parseId($v): ?int
    {
        return PanelDnsResellerDriftSync::parseId($v);
    }

    /**
     * A yes/no module option is on. WHMCS stores a ticked box as 'on'; 'yes' (the
     * ConfigOptions default) and '1' are accepted too (WELCOME-01).
     *
     * @internal public for unit tests.
     */
    public static function isYes($value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['on', 'yes', '1', 'true'], true);
    }

    /**
     * ADDON-ZONES-01 (v1.9.6): the only predefined-addon names that grant zones. The whole
     * name must match; there is no fallback.
     *
     * ADDON-NAME-01 (v1.10.0): a customer sees this name in the cart and on invoices, so
     * any words may come before "+N Zones": "Extra DNS +10 Zones", "Acme DNS +10 Zones" or,
     * as before, "PanelDNS +10 Zones". "+10 Domains" works too. Only addons on a service of
     * this module are read. The name must still END in "+N Zones".
     */
    const ZONE_PACK_PATTERN = '/^(?:[^+]*[^+\s])?\s*\+\s*(\d{1,5})\s*(?:zones?|domains?)\s*$/iu';

    /**
     * ADDON-ZONES-01: while an addon hook runs, the state the addon is moving to
     * (tblhostingaddons.id => active), so the count does not depend on whether WHMCS has
     * written the addon's new status before running the hook.
     *
     * @var array<int,bool>
     */
    public static $addonStateOverride = [];

    /**
     * ADDON-ZONES-01: the zones an addon of this name grants; 0 when it is not a PanelDNS
     * zone pack.
     *
     * @internal public for unit tests.
     */
    public static function zonePackSize(string $addonName): int
    {
        return preg_match(self::ZONE_PACK_PATTERN, $addonName, $m) ? (int) $m[1] : 0;
    }

    /**
     * ADDON-ZONES-01: the extra zones the service's ACTIVE PanelDNS zone-pack addons
     * grant, counted from tblhostingaddons each time. Throws on a DB error: a limit
     * computed without the addons would take zones away.
     */
    public static function addonZones(int $serviceId): int
    {
        if ($serviceId <= 0) return 0;

        $rows = \WHMCS\Database\Capsule::table('tblhostingaddons')
            ->join('tbladdons', 'tblhostingaddons.addonid', '=', 'tbladdons.id')
            ->where('tblhostingaddons.hostingid', $serviceId)
            ->select(['tblhostingaddons.id', 'tblhostingaddons.status', 'tbladdons.name'])
            ->get();

        $zones = 0;
        foreach ($rows as $row) {
            $id     = (int) ($row->id ?? 0);
            $active = self::$addonStateOverride[$id] ?? ((string) ($row->status ?? '') === 'Active');
            if ($active) {
                $zones += self::zonePackSize((string) ($row->name ?? ''));
            }
        }
        return $zones;
    }

    /**
     * ADDON-01 / ADDON-ZONES-01 (v1.9.6): a PanelDNS zone-pack addon on one of this
     * module's services changed state; re-apply the service's limits.
     *
     * The limit is recomputed, not adjusted: product (or "Domain Limit" Configurable
     * Option) limit + every active zone pack on the service (addonZones()), through
     * WHMCS's ModuleChangePackage, i.e. this module's own ChangePackage — the same
     * function CreateAccount and package upgrades use. Up to 1.9.5 every addon on the
     * service, whatever it was, added the number in its name or 5 by default, and
     * suspend/terminate subtracted it again: any cheap addon granted 5 zones, suspend +
     * unsuspend lost zones for good (AddonUnsuspended was not hooked), suspend + terminate
     * subtracted twice, and the next ChangePackage reset the grants.
     *
     * @param int  $serviceId      WHMCS hosting service id (tblhosting.id)
     * @param int  $addonId        predefined addon id (tbladdons.id)
     * @param int  $hostingAddonId the service's addon row (tblhostingaddons.id; the hook's 'id')
     * @param bool $active         the state the addon is moving to
     */
    public static function onAddonChange(int $serviceId, int $addonId, int $hostingAddonId, bool $active): void
    {
        if ($serviceId <= 0 || $addonId <= 0) {
            return;
        }

        try {
            $service = \WHMCS\Database\Capsule::table('tblhosting')
                ->join('tblservers', 'tblhosting.server', '=', 'tblservers.id')
                ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
                ->where('tblhosting.id', $serviceId)
                ->whereIn('tblproducts.servertype', self::SERVERTYPES)
                ->select([
                    'tblhosting.dedicatedip as sub_client_id',
                    'tblservers.hostname as server_hostname',
                    'tblservers.accesshash as server_key',
                    'tblservers.secure as server_secure',
                    'tblservers.port as server_port',
                ])
                ->first();

            if (!$service) {
                return;
            }

            // ID-STRICT-01 (v1.9.6): only a plain id in Dedicated IP.
            if (self::parseId($service->sub_client_id ?? null) === null) {
                return;
            }

            // Resolve the addon name (the hook does not pass it). Any other addon on the
            // service (support, SSL, a free extra) changes nothing.
            $addonName = (string) \WHMCS\Database\Capsule::table('tbladdons')
                ->where('id', $addonId)
                ->value('name');
            if (self::zonePackSize($addonName) <= 0) {
                return;
            }

            self::$addonStateOverride = $hostingAddonId > 0 ? [$hostingAddonId => $active] : [];
            try {
                $result = localAPI('ModuleChangePackage', ['serviceid' => $serviceId]);
            } finally {
                self::$addonStateOverride = [];
            }
            if (($result['result'] ?? '') !== 'success') {
                logActivity("PanelDNS: re-applying the zone limit of service #{$serviceId} after an addon change failed: "
                    . substr((string) ($result['message'] ?? 'unknown error'), 0, 200));
            }
        } catch (\Throwable $e) {
            // SEC-L06: log class only — exception messages may contain PII or SQL fragments.
            logActivity('PanelDNS addon hook error (' . get_class($e) . ')');
        }
    }

    /**
     * CLIENT-SYNC-01: push name changes from WHMCS to PanelDNS.
     *
     * Called from the ClientEdit hook whenever a WHMCS client's profile is updated.
     * PATCHes the sub-client of every Active/Suspended paneldnsreseller service the
     * client has. Silently no-ops if the client has no PanelDNS service.
     *
     * CLIENT-SYNC-02 (v1.9.3): sends `name` only. Up to 1.9.2 this also sent `email`
     * and `locale`; PanelDNS's PATCH /api/v1/sub-clients/{id} validates name, status,
     * zone_limit and max_records and drops everything else (the email is fixed as the
     * sub-client's SSO identity), so those two were silently ignored.
     */
    public static function onClientEdit(int $userId, string $firstName, string $lastName): void
    {
        if ($userId <= 0) return;

        $patch = self::clientEditPatch($firstName, $lastName);
        if ($patch === []) return;

        try {
            $services = \WHMCS\Database\Capsule::table('tblhosting')
                ->join('tblservers',  'tblhosting.server',    '=', 'tblservers.id')
                ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
                ->where('tblhosting.userid', $userId)
                ->whereIn('tblhosting.domainstatus', ['Active', 'Suspended'])
                ->whereIn('tblproducts.servertype', self::SERVERTYPES)
                ->select([
                    'tblhosting.dedicatedip as sub_client_id',
                    'tblservers.hostname as server_hostname',
                    'tblservers.accesshash as server_key',
                    'tblservers.secure as server_secure',
                    'tblservers.port as server_port',
                ])
                ->get();

            foreach ($services as $service) {
                // ID-STRICT-01 (v1.9.6): '203.0.113.5' must not rename sub-client 203.
                $subClientId = self::parseId($service->sub_client_id ?? null);
                if ($subClientId === null) continue;
                $resp = self::apiForServer($service)->patchSubClient($subClientId, $patch);
                if (!($resp['ok'] ?? false)) {
                    logActivity('PanelDNS client sync failed for sub-client ' . $subClientId . ': '
                        . substr((string) ($resp['error'] ?? 'unknown'), 0, 200));
                }
            }
        } catch (\Throwable $e) {
            logActivity('PanelDNS client sync error (' . get_class($e) . ')');
        }
    }

    /**
     * The PATCH body for a profile change — only fields PanelDNS accepts.
     *
     * @internal public for unit tests.
     * @return array<string,string>
     */
    public static function clientEditPatch(string $firstName, string $lastName): array
    {
        $name = trim((string) preg_replace('/\s+/', ' ', "{$firstName} {$lastName}"));
        if ($name === '') return [];
        // PanelDNS validates name max:128.
        return ['name' => mb_substr($name, 0, 128)];
    }

    /**
     * GRACE-02: delete sub-clients whose grace period has expired.
     *
     * Runs nightly from the DailyCronJob hook. Looks for Terminated paneldnsreseller
     * services with a [paneldns-grace:YYYY-MM-DD] marker in tblhosting.notes where the
     * deadline date is today or in the past, then hard-deletes the sub-client and
     * removes the marker.
     *
     * Terminated WHMCS services are excluded from PanelDnsResellerDriftSync, so the
     * suspended sub-client is never accidentally re-activated before deletion.
     */
    public static function processExpiredGracePeriods(): void
    {
        $today = date('Y-m-d');

        try {
            // GRACE-03 (v1.9.3): filter to THIS module. The query had no servertype
            // filter, so it could pick up a platform-module (or any other) Terminated
            // service carrying the marker text and send a DELETE for whatever id sat in
            // its dedicatedip field.
            $services = \WHMCS\Database\Capsule::table('tblhosting')
                ->join('tblservers',  'tblhosting.server',    '=', 'tblservers.id')
                ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
                ->whereIn('tblproducts.servertype', self::SERVERTYPES)
                ->where('tblhosting.domainstatus', 'Terminated')
                ->where('tblhosting.notes', 'like', '%[paneldns-grace:%')
                ->select([
                    'tblhosting.id as service_id',
                    'tblhosting.dedicatedip as sub_client_id',
                    'tblhosting.notes',
                    'tblservers.hostname as server_hostname',
                    'tblservers.accesshash as server_key',
                    'tblservers.secure as server_secure',
                    'tblservers.port as server_port',
                ])
                ->get();

            foreach ($services as $svc) {
                $deadline = self::graceDeadline((string) $svc->notes);
                if ($deadline === null || $deadline > $today) continue; // no marker / not yet expired

                // ID-STRICT-01 (v1.9.6): a value that is not a plain id (an IP address in
                // Dedicated IP) deletes nothing and keeps the marker for an admin. An empty
                // value still just clears the marker.
                $subClientId = (int) self::parseId($svc->sub_client_id ?? null);
                if ($subClientId === 0 && trim((string) ($svc->sub_client_id ?? '')) !== '') {
                    logActivity("PanelDNS: grace period expired for service #{$svc->service_id}, but its Dedicated IP is not"
                        . ' a sub-client id. Nothing was deleted; the grace marker is kept for you to check the service.');
                    continue;
                }

                // NO-EMAIL-LINK-02 (v1.9.4): CreateAccount no longer re-links a re-order to
                // the client's old sub-client, so that is now an admin step (Dedicated IP +
                // Create) that leaves this old service's marker in place. If a live service
                // of this module now uses the sub-client, keep it and drop the stale marker.
                $liveId = $subClientId > 0
                    ? self::liveServiceUsing($subClientId, (int) $svc->service_id, (string) $svc->server_hostname)
                    : null;
                if ($liveId !== null) {
                    try {
                        \WHMCS\Database\Capsule::table('tblhosting')
                            ->where('id', $svc->service_id)
                            ->update(['notes' => self::stripGraceMarker((string) $svc->notes)]);
                    } catch (\Throwable $e) { /* swallow — retried next cron, still guarded */ }
                    logActivity("PanelDNS: grace period expired for service #{$svc->service_id}, but sub-client {$subClientId}"
                        . " is now used by live service #{$liveId} — not deleted; grace marker removed.");
                    continue;
                }

                if ($subClientId > 0) {
                    try {
                        $api = self::apiForServer($svc);
                        // TERM-ZONES-02 (v1.9.7): PanelDNS 3.106.1+ deletes the zones with
                        // the sub-client (Panel Sync zones go back to the org) and keeps
                        // the sub-client if a zone delete fails, so a failure below keeps
                        // the marker and the next cron retries.
                        $resp = $api->deleteSubClient($subClientId);
                    } catch (\Throwable $e) {
                        logActivity('PanelDNS grace delete failed for service #' . $svc->service_id
                            . ' (' . get_class($e) . ')');
                        continue; // leave marker in place so the next cron retries
                    }
                    // GRACE-04 (v1.9.3): the API result used to be ignored, so a refused
                    // or failed delete still cleared the marker and the sub-client was
                    // never deleted. The marker is now cleared only on success (or 404,
                    // already gone).
                    if (!self::graceDeleteSucceeded($resp)) {
                        logActivity('PanelDNS grace delete failed for sub-client ' . $subClientId
                            . ' (service #' . $svc->service_id . '): '
                            . substr((string) ($resp['error'] ?? 'unknown'), 0, 200) . ' Will retry on the next cron.');
                        continue;
                    }
                }

                // Remove only the marker — the rest of the notes belong to the admin.
                try {
                    \WHMCS\Database\Capsule::table('tblhosting')
                        ->where('id', $svc->service_id)
                        ->update(['notes' => self::stripGraceMarker((string) $svc->notes)]);
                } catch (\Throwable $e) { /* swallow */ }

                if ($subClientId > 0) {
                    self::logSubClientDeleted($subClientId, $resp, "service #{$svc->service_id}, grace period expired");
                } else {
                    logActivity("PanelDNS: grace period expired for service #{$svc->service_id}, which has no sub-client;"
                        . ' grace marker removed.');
                }
            }
        } catch (\Throwable $e) {
            logActivity('PanelDNS grace period cron error (' . get_class($e) . ')');
        }
    }

    /**
     * TERM-ZONES-02 (v1.9.7): log a successful DELETE /api/v1/sub-clients/{id}.
     *
     * PanelDNS 3.106.1+ answers `data.zones_deleted` (how many of the sub-client's zones it
     * deleted; Panel Sync zones are not counted, they go back to the org) and, when a DNS
     * server refused a zone delete, a top-level `warning` naming the zones still on that
     * server (PanelDNS deleted them and its nightly purge retries). An older server sends
     * neither and leaves the zones in place as org-level zones, so the log says so.
     */
    public static function logSubClientDeleted(int $subClientId, array $resp, string $context): void
    {
        $data = is_array($resp['data'] ?? null) ? $resp['data'] : [];
        if ((int) ($resp['status'] ?? 0) === 404) {
            $msg = "PanelDNS: sub-client {$subClientId} was already deleted ({$context})";
        } elseif (array_key_exists('zones_deleted', $data)) {
            $msg = "PanelDNS: deleted sub-client {$subClientId} and " . (int) $data['zones_deleted'] . " zone(s) ({$context})";
        } else {
            $msg = "PanelDNS: deleted sub-client {$subClientId} ({$context}). The server did not report deleting its"
                . ' zones (PanelDNS before 3.106.1 keeps them as org-level zones); check them in PanelDNS.';
        }
        $warning = self::responseWarning($resp);
        if ($warning !== null) {
            $msg .= ' Warning from PanelDNS: ' . substr($warning, 0, 300);
        }
        if (function_exists('logActivity')) {
            logActivity($msg);
        }
    }

    /**
     * DELETE-REFUSED: the top-level `warning` of a 200 delete (DELETE /zones/{id} and
     * DELETE /sub-clients/{id}), or null. Read from the raw body because the shared API
     * client keeps only `data` and `meta`.
     */
    public static function responseWarning(array $resp): ?string
    {
        if (!($resp['ok'] ?? false) || !is_string($resp['raw_body'] ?? null)) {
            return null;
        }
        $decoded = json_decode($resp['raw_body'], true);
        $w = is_array($decoded) ? ($decoded['warning'] ?? null) : null;
        return is_string($w) && trim($w) !== '' ? trim($w) : null;
    }

    /**
     * The id of another not-ended paneldnsreseller service on the same PanelDNS host whose
     * Dedicated IP is this sub-client, or null. Throws on a DB error so the caller's
     * per-run catch leaves every marker in place rather than deleting on a failed check.
     */
    private static function liveServiceUsing(int $subClientId, int $excludeServiceId, string $hostname): ?int
    {
        $row = \WHMCS\Database\Capsule::table('tblhosting')
            ->join('tblservers',  'tblhosting.server',    '=', 'tblservers.id')
            ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
            ->whereIn('tblproducts.servertype', self::SERVERTYPES)
            ->where('tblhosting.dedicatedip', (string) $subClientId)
            ->where('tblhosting.id', '!=', $excludeServiceId)
            ->whereNotIn('tblhosting.domainstatus', ['Terminated', 'Cancelled', 'Fraud'])
            ->where('tblservers.hostname', $hostname)
            ->select(['tblhosting.id'])
            ->first();
        return $row ? (int) $row->id : null;
    }

    /**
     * The YYYY-MM-DD deadline from a [paneldns-grace:…] marker, or null.
     *
     * @internal public for unit tests.
     */
    public static function graceDeadline(string $notes): ?string
    {
        return preg_match('/\[paneldns-grace:(\d{4}-\d{2}-\d{2})\]/', $notes, $m) ? $m[1] : null;
    }

    /**
     * The notes with any grace marker removed.
     *
     * @internal public for unit tests.
     */
    public static function stripGraceMarker(string $notes): string
    {
        $out = (string) preg_replace('/\[paneldns-grace:[^\]]*\]/', '', $notes);
        return trim((string) preg_replace("/(\r?\n){3,}/", "\n\n", $out));
    }

    /**
     * The notes with a grace marker appended (replacing any earlier one). The terminate
     * path used to overwrite the whole notes field with the marker.
     *
     * @internal public for unit tests.
     */
    public static function withGraceMarker(string $notes, string $deadline): string
    {
        $kept = self::stripGraceMarker($notes);
        return ($kept !== '' ? $kept . "\n" : '') . "[paneldns-grace:{$deadline}]";
    }

    /**
     * A grace delete is done when PanelDNS deleted the sub-client, or reports that it
     * no longer exists (404 — e.g. the reseller removed it by hand).
     *
     * @internal public for unit tests.
     */
    public static function graceDeleteSucceeded(array $resp): bool
    {
        return !empty($resp['ok']) || (int) ($resp['status'] ?? 0) === 404;
    }

    /**
     * Build a reseller-mode PanelDnsResellerApi from a joined server row.
     * Expects ->server_hostname, ->server_key (tblservers.accesshash as stored),
     * ->server_secure, ->server_port.
     */
    private static function apiForServer(object $service): PanelDnsResellerApi
    {
        if (self::$apiFactory !== null) {
            return (self::$apiFactory)($service);
        }

        $secure = (bool) $service->server_secure;
        $port   = (int) $service->server_port;

        // SEC-H7: SSRF pre-flight — validate server hostname before building the API client.
        // This path bypasses __construct() and constructs PanelDnsResellerApi directly.
        // A fail-fast only: the enforcing check is the client's pinned pre-flight (SSRF-PIN-01).
        $hookResolved = gethostbyname($service->server_hostname);
        if (filter_var($hookResolved, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new \RuntimeException('paneldnsreseller: server hostname resolves to a private/reserved IP address.');
        }

        // KEY-READ-01: decrypted or as stored, whichever is the token.
        $key = PanelDnsResellerApi::serverKey((string) ($service->server_key ?? ''));
        if ($key === '') {
            logActivity('PanelDNS: API key unreadable for server ' . substr((string) $service->server_hostname, 0, 100)
                . ". Enter the API token in the server's Access Hash again and save it.");
            throw new \RuntimeException('paneldnsreseller: API key unreadable.');
        }

        $baseUrl = ($secure ? 'https' : 'http')
            . '://' . $service->server_hostname
            . ($port && !in_array($port, [80, 443], true) ? ':' . $port : '');

        return new PanelDnsResellerApi(
            $baseUrl,
            $key,
            PanelDnsResellerApi::MODE_RESELLER,
            $secure
        );
    }
}
