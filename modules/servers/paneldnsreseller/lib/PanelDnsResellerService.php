<?php

/**
 * PanelDnsResellerService — mirror of PanelDnsPlatformService for the
 * reseller-tier module. Talks to /api/v1 with a per-user Sanctum token
 * instead of /platform/v1 with PLATFORM_API_KEY.
 *
 * Sub-client ID is stored in the WHMCS service's `dedicatedip` field.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

// BUILD-ZIP-01 (v1.9.3): every dependency comes from this module's own lib/. build.php
// copies shared/*.php there. Up to 1.9.2 this required __DIR__ . '/../../../shared/…',
// i.e. modules/shared/, which the release ZIP does not contain — the module fataled on
// load from v1.4.1 on.
require_once __DIR__ . '/PanelDnsApi.php';
require_once __DIR__ . '/LicenceCheck.php';
require_once __DIR__ . '/WelcomeMail.php';
require_once __DIR__ . '/DriftSync.php'; // RESYNC-01
require_once __DIR__ . '/PanelDnsResellerHooks.php'; // grace-marker helpers
require_once __DIR__ . '/PanelDnsResellerLang.php';
require_once __DIR__ . '/PanelDnsResellerText.php';
require_once __DIR__ . '/EmbeddedDnsManager.php';
require_once __DIR__ . '/PanelDnsResellerStaffView.php'; // STAFF-VIEW-01

class PanelDnsResellerService
{
    /** WHMCS module name (the folder name) — tblproducts.servertype. */
    const MODULE = 'paneldnsreseller';

    /** PanelDNS pages sub-clients at a fixed 50; 100 pages = 5,000 sub-clients. */
    const LIST_ACCOUNTS_MAX_PAGES = 100;

    /** Cache lifetimes (seconds). */
    const TTL_SUMMARY     = 60;
    const TTL_ORG         = 300;
    const TTL_NAMESERVERS = 300;

    /** USAGE-SRV-01: summary calls per server in one UsageUpdate run (about 3 minutes). */
    const USAGE_MAX_PER_RUN = 150;

    /** USAGE-SRV-01: stop after this many connection failures in a row. */
    const USAGE_MAX_UNREACHABLE = 3;

    /**
     * USAGE-SRV-01: 1.2 seconds between calls, 50 a minute. The lowest PanelDNS plan allows
     * 60 a minute per organisation, shared with the client area.
     */
    const USAGE_PACE_MICROSECONDS = 1200000;

    /**
     * @internal test seam — called instead of the pause between UsageUpdate calls.
     * @var null|\Closure
     */
    public static $usagePause = null;

    /**
     * @internal test seam — when set, called with the WHMCS params instead of building
     * a real API client (which also runs the DNS-based SSRF pre-flight).
     * @var null|\Closure
     */
    public static $apiFactory = null;

    public static function run(string $action, array $params): string
    {
        try {
            return (new self($params))->{$action}();
        } catch (\Throwable $e) {
            // FIX-C2: never surface exception messages to WHMCS return values — they
            // may contain server hostnames, tokens, or SQL fragments.
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'error:' . $action, [], get_class($e) . ': ' . $e->getMessage(), '');
            }
            return $e->getMessage() === self::KEY_UNREADABLE
                ? self::MSG_KEY_UNREADABLE
                : 'PanelDNS: provisioning error (see module log).';
        }
    }

    /** KEY-READ-01: buildApi() threw because the server row holds no usable API token. */
    private const KEY_UNREADABLE = 'paneldnsreseller: API key unreadable.';

    const MSG_KEY_UNREADABLE = "API key unreadable. Enter the PanelDNS API token in the server's Access Hash again and save it.";

    /** @var array */ private $params;
    /** @var PanelDnsResellerApi */ private $api;

    private function __construct(array $params)
    {
        $this->params = $params;
        $this->api    = self::buildApi($params);
    }

    /**
     * The API client for a set of WHMCS server params, after the SSRF pre-flight.
     *
     * @throws \RuntimeException when the hostname resolves to a private/reserved address
     */
    private static function buildApi(array $params): PanelDnsResellerApi
    {
        if (self::$apiFactory !== null) {
            return (self::$apiFactory)($params);
        }

        $hostname = $params['serverhostname'] ?? 'localhost';

        // FIX-H4 / SEC-H7: SSRF pre-flight — reject hostnames that resolve to private/reserved IPs.
        // A fail-fast only: the enforcing check is PanelDnsResellerApi's resolve-once-and-pin
        // before each request (SSRF-PIN-01), since this answer can differ from cURL's.
        $resolved = gethostbyname($hostname);
        if (
            filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
        ) {
            throw new \RuntimeException('paneldnsreseller: server hostname resolves to a private/reserved IP address.');
        }

        // KEY-READ-01: WHMCS normally passes the Access Hash ready to use; serverKey()
        // also copes with one passed as stored.
        $key = PanelDnsResellerApi::serverKey((string) ($params['serveraccesshash'] ?? ''));
        if ($key === '') {
            throw new \RuntimeException(self::KEY_UNREADABLE);
        }

        $baseUrl = (!empty($params['serversecure']) ? 'https' : 'http')
            . '://' . $hostname
            . (!empty($params['serverport']) && !in_array((int) $params['serverport'], [80, 443], true)
                ? ':' . (int) $params['serverport'] : '');

        return new PanelDnsResellerApi(
            $baseUrl,
            $key,
            PanelDnsResellerApi::MODE_RESELLER,
            (bool) ($params['serversecure'] ?? true)
        );
    }

    /**
     * The PanelDNS sub-client this service is linked to: tblhosting.dedicatedip only.
     *
     * NO-EMAIL-LINK-03 (v1.9.4): up to 1.9.3 a product custom field named
     * `paneldns_sub_client_id` was read FIRST. A product custom field that is not
     * Admin Only can be filled in by the client on the order form, so a client could
     * name any sub-client id in the org and Create, SSO, Suspend and Terminate would act
     * on it — account takeover by id. The module never wrote that field and no docs
     * mention it. Dedicated IP is admin-only in WHMCS and is where the module stores
     * the id PanelDNS issued for this service.
     */
    private function subClientId(): ?int
    {
        $v = $this->params['model']?->dedicatedip ?? null;
        $v = is_scalar($v) ? trim((string) $v) : '';
        if ($v === '' || !ctype_digit($v)) {
            return null;
        }
        $id = (int) $v;
        return $id > 0 ? $id : null;
    }

    /** @return bool false when WHMCS could not save it */
    private function setSubClientId(int $id): bool
    {
        if (!empty($this->params['serviceid'])) {
            try {
                \WHMCS\Database\Capsule::table('tblhosting')
                    ->where('id', $this->params['serviceid'])
                    // SYNC-ID-01: Username too, for WHMCS's Server Sync. Never read back.
                    ->update(['dedicatedip' => (string) $id, 'username' => (string) $id]);
            } catch (\Throwable $e) {
                return false;
            }
        }
        return true;
    }

    // ── Cache helpers ─────────────────────────────────────────────────────────

    private static function cacheGet(string $key)
    {
        try {
            if (class_exists('\\WHMCS\\Cache\\Store')) {
                return (new \WHMCS\Cache\Store)->get($key);
            }
        } catch (\Throwable $e) { /* fall through to a live call */ }
        return null;
    }

    private static function cachePut(string $key, $value, int $ttl): void
    {
        try {
            if (class_exists('\\WHMCS\\Cache\\Store')) {
                (new \WHMCS\Cache\Store)->put($key, $value, $ttl);
            }
        } catch (\Throwable $e) { /* swallow — the next call goes live */ }
    }

    /**
     * RATE-CALLS-01: GET /api/v1/summary, cached per server+token. The org's slug,
     * portal link and id change rarely; the welcome email, resend and duplicate-email
     * paths all need it.
     */
    private function orgSummary(): ?array
    {
        $key = 'paneldns-org-summary:' . $this->api->identityHash();
        $cached = self::cacheGet($key);
        if (is_array($cached)) {
            return $cached;
        }
        $sum = $this->api->summary();
        if (!$sum['ok'] || !is_array($sum['data'])) {
            return null;
        }
        self::cachePut($key, $sum['data'], self::TTL_ORG);
        return $sum['data'];
    }

    /**
     * Resolve the nameserver list for a product/service.
     * Prefers per-product NS overrides (configoption4-7); falls back to the org's
     * nameservers from /api/v1/org/nameservers (orgNameservers()), cached 5 minutes per
     * server+token (RATE-CALLS-01: the overview page used to call it on every view).
     *
     * Shared by the overview card, the welcome email and the service notes. The records
     * page prefers the zone's own `nameservers` (zoneNameservers()).
     *
     * @return string[] e.g. ['ns1.example.com', 'ns2.example.com']
     */
    public static function nameserversFor(PanelDnsResellerApi $api, array $params): array
    {
        $overrides = array_values(array_filter([
            trim((string) ($params['configoption4'] ?? '')),
            trim((string) ($params['configoption5'] ?? '')),
            trim((string) ($params['configoption6'] ?? '')),
            trim((string) ($params['configoption7'] ?? '')),
        ], fn ($v) => $v !== ''));

        if (!empty($overrides)) return $overrides;

        // NS-EFFECTIVE-01: a new key, so a list cached from `nameservers` by 1.9.6 is not
        // served for another five minutes after the upgrade.
        $key = 'paneldns-org-ns-effective:' . $api->identityHash();
        $cached = self::cacheGet($key);
        if (is_array($cached)) {
            return $cached;
        }

        $resp = $api->nameservers();
        if (!$resp['ok']) {
            return []; // not cached — try again next time
        }
        $ns = self::orgNameservers(is_array($resp['data']) ? $resp['data'] : null);
        self::cachePut($key, $ns, self::TTL_NAMESERVERS);
        return $ns;
    }

    /**
     * NS-EFFECTIVE-01 (v1.9.7): the list to show from a GET /api/v1/org/nameservers `data`.
     *
     * `nameservers` is the org's configured white-label set, verified or not, so a
     * customer could be told to delegate to names that do not answer. PanelDNS 3.152.0
     * adds `effective`: what the org's new zones actually get (its verified white-label
     * names, else its server group's, else the platform's Default Nameservers). Use it;
     * fall back to `nameservers` only when `effective` is absent (an older server).
     *
     * @internal public for unit tests.
     * @return string[]
     */
    public static function orgNameservers(?array $data): array
    {
        if ($data === null) return [];
        $list = array_key_exists('effective', $data) ? $data['effective'] : ($data['nameservers'] ?? []);
        return self::cleanNameserverList($list);
    }

    /**
     * NS-ZONE-01 (v1.9.7): the "point your domain here" list for one zone.
     *
     * The zone resource carries `nameservers` (ZoneApiResource, PROVIDER-NS-01): the ones
     * the zone's DNS provider assigned (Cloudflare, Route 53, ...), else the org's ns1-ns4.
     * That is the zone's real delegation, which the org-wide list is not when the zone is on
     * a provider with its own nameservers. Empty (not read from the provider yet, or an older
     * server without the field) falls back to nameserversFor().
     *
     * @internal public for unit tests.
     * @return string[]
     */
    public static function zoneNameservers(PanelDnsResellerApi $api, array $params, array $zone): array
    {
        $own = self::cleanNameserverList($zone['nameservers'] ?? []);
        return $own !== [] ? $own : self::nameserversFor($api, $params);
    }

    /** @return string[] trimmed, non-empty, unique hostnames from an API list. */
    private static function cleanNameserverList($list): array
    {
        if (!is_array($list)) return [];
        $out = [];
        foreach ($list as $ns) {
            $ns = is_scalar($ns) ? trim((string) $ns) : '';
            if ($ns !== '') $out[] = $ns;
        }
        return array_values(array_unique($out));
    }

    private function resolveNameservers(): array
    {
        return self::nameserversFor($this->api, $this->params);
    }

    /**
     * NS-NOTES-01: write the nameservers for this product into WHMCS service notes.
     *
     * Gives support staff instant visibility of "point this domain here" without
     * needing to log into PanelDNS. Best-effort: failures are swallowed so a
     * notes-write failure never blocks provisioning.
     *
     * NS-NOTES-02 (v1.9.8): only the module's own marked block is replaced
     * (withNameserverNotes()); the admin's notes and the module's other markers stay. Up to
     * 1.9.7 this overwrote the whole notes field, so a re-provision (Create on a re-linked
     * service) erased the admin's notes, a grace marker or a drift not-found flag.
     */
    private function writeNameserversToServiceNotes(): void
    {
        $serviceId = (int) ($this->params['serviceid'] ?? 0);
        if ($serviceId <= 0) return;

        $ns = $this->resolveNameservers();
        if (empty($ns)) return;

        try {
            $notes = (string) \WHMCS\Database\Capsule::table('tblhosting')->where('id', $serviceId)->value('notes');
            $new   = self::withNameserverNotes($notes, $ns);
            if ($new !== $notes) {
                \WHMCS\Database\Capsule::table('tblhosting')
                    ->where('id', $serviceId)
                    ->update(['notes' => $new]);
            }
        } catch (\Throwable $e) { /* swallow — best-effort */ }
    }

    /** NS-NOTES-02: the block the module owns in tblhosting.notes. */
    const NS_NOTES_OPEN  = '[paneldns-nameservers]';
    const NS_NOTES_CLOSE = '[/paneldns-nameservers]';

    /**
     * NS-NOTES-02: the notes with the module's nameserver block set to $ns and everything
     * else kept.
     *
     * The block sits between NS_NOTES_OPEN and NS_NOTES_CLOSE at the top of the notes, so
     * it can be found and replaced again. Before 1.9.8 the module wrote an unmarked
     * "PanelDNS Nameservers:" header followed by one hostname per line (as the whole
     * notes field); that legacy block is recognised (only lines that look like a dotted
     * hostname) and replaced too, so an upgraded service does not list its nameservers
     * twice. Text the admin typed, and the grace / drift markers, are left where they are.
     *
     * @param list<string> $ns
     * @internal public for unit tests.
     */
    public static function withNameserverNotes(string $notes, array $ns): string
    {
        $open  = preg_quote(self::NS_NOTES_OPEN, '/');
        $close = preg_quote(self::NS_NOTES_CLOSE, '/');
        $rest  = (string) preg_replace('/' . $open . '.*?' . $close . '[ \t]*(\r?\n)?/s', '', $notes);
        // The pre-1.9.8 unmarked block: the header, then hostname lines only.
        $rest  = (string) preg_replace(
            '/^PanelDNS Nameservers:[ \t]*(\r?\n|$)([A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+\.?[ \t]*(\r?\n|$))*/m',
            '',
            $rest
        );
        $rest  = trim((string) preg_replace("/(\r?\n){3,}/", "\n\n", $rest));

        $block = self::NS_NOTES_OPEN . "\nPanelDNS Nameservers:\n" . implode("\n", $ns) . "\n" . self::NS_NOTES_CLOSE;
        return $block . ($rest !== '' ? "\n" . $rest : '');
    }

    /** Zone + record limits for this order (Configurable Options win — CONF-01). */
    private function limits(): array
    {
        return self::limitsFor(
            $this->params['configoption1'] ?? 5,
            $this->params['configoption2'] ?? 100,
            (array) ($this->params['configoptions'] ?? []),
            (int) ($this->params['serviceid'] ?? 0)
        );
    }

    /**
     * The limits of one service: used by Create, ChangePackage and Bulk Sync
     * (BULK-LIMITS-01, v1.10.0: Bulk Sync used the product's values alone and ignored what
     * the customer ordered).
     *
     * @param array $orderOptions Configurable Options of the order, name => value
     */
    private static function limitsFor($productZones, $productRecords, array $orderOptions, int $serviceId): array
    {
        // CONF-01: WHMCS Configurable Options (per-order) take precedence over
        // product-level config options so resellers can offer tiered plans at checkout.
        // Set up a Configurable Option named exactly "Domain Limit" on the product to
        // let customers choose at order time.
        // OPTION-NAMES-01 (v1.10.1): "Zone Limit" and "Max Records Per Zone", the names before
        // 1.10.1, still work: a reseller's existing order options carry them.
        $zoneLimit  = self::orderedLimit($orderOptions['Domain Limit'] ?? $orderOptions['Zone Limit'] ?? null, (int) $productZones);
        $maxRecords = self::orderedLimit($orderOptions['Max Records Per Domain'] ?? $orderOptions['Max Records Per Zone'] ?? null, (int) $productRecords);

        // ADDON-ZONES-01 (v1.9.6): plus every active "… +N Zones" addon on this
        // service, so CreateAccount, a package upgrade and an addon change all set the same
        // limit. Up to 1.9.5 ChangePackage reset the limit to the product value and wiped
        // the addon grants. 0 means "inherit the org plan" (no per-sub-client cap) and
        // stays 0: adding a pack to it would impose a cap.
        if ($zoneLimit > 0) {
            $zoneLimit += PanelDnsResellerHooks::addonZones($serviceId);
        }

        // PanelDNS validates zone_limit 0–10,000 and max_records 0–100,000.
        return [
            'zone_limit'  => max(0, min(10000, $zoneLimit)),
            'max_records' => max(0, min(100000, $maxRecords)),
        ];
    }

    /**
     * ORDER-ZERO-01 (v1.10.0): the limit an order asks for; 0 = no limit of its own.
     *
     * Only the word "unlimited" as the option's value removes the limit. Everything else
     * that is not a positive number (0, where a Quantity option starts, blank, negative,
     * other text) gives the product's own limit. Up to 1.9.9 a negative number or text
     * became 0, which PanelDNS reads as no limit. "25 Zones" stays 25, as before.
     *
     * $value comes from `configoptions`, whose values the reseller defines; a custom field,
     * which a customer can type in, is never read. A value may be written "value|label",
     * and the part before the | is the value:
     * https://docs.whmcs.com/8-13/products/configuration-options/configurable-options/
     */
    private static function orderedLimit($value, int $product): int
    {
        $value = is_scalar($value) ? strtolower(trim(explode('|', (string) $value, 2)[0])) : '';
        if ($value === 'unlimited') return 0;
        return (int) $value > 0 ? (int) $value : $product;
    }

    /**
     * WHMCS stores a ticked yesno module option as 'on' ('' when unticked); the default
     * from ConfigOptions() is 'yes'. WELCOME-01 (v1.9.3): the welcome-email check
     * compared against 'yes' only, so a product saved with the box ticked ('on') never
     * sent the email.
     */
    private static function yes($value, bool $default): bool
    {
        if ($value === null) return $default;
        return PanelDnsResellerHooks::isYes($value);
    }

    /**
     * POST /api/v1/sub-clients payload. Pure — exposed for unit tests.
     *
     * NO-PASSWORD-01 (v1.10.0): the WHMCS service password is never sent. The customer
     * does not see it in PanelDNS's rules (length, known leaks), so an order could fail
     * over a password nobody chose; and customers sign in through WHMCS. PanelDNS accepts
     * an account without one, and they can set one with the portal's reset. Up to 1.9.9
     * one of 12 to 255 characters was sent (PASSWORD-01).
     *
     * @internal
     */
    public static function createPayload(array $clientsDetails, array $limits, string $legalVersion): array
    {
        $email = trim((string) ($clientsDetails['email'] ?? ''));
        $name  = trim(($clientsDetails['firstname'] ?? '') . ' ' . ($clientsDetails['lastname'] ?? ''));
        if ($name === '') $name = $email !== '' ? $email : 'unknown';

        $payload = [
            // PanelDNS validates name max:128.
            'name'               => mb_substr($name, 0, 128),
            'email'              => $email,
            'zone_limit'         => $limits['zone_limit'],
            'max_records'        => $limits['max_records'],
            'status'             => 'active',
            'terms_acknowledged' => true,
        ];

        if ($legalVersion !== '') {
            $payload['terms_version'] = $legalVersion;
        }
        return $payload;
    }

    public function createAccount(): string
    {
        // P2.1: bundled-with-PanelDNS-subscription licence check. Only gates
        // CreateAccount — existing services keep working even if the
        // reseller's PanelDNS subscription lapses (so their customers don't
        // lose DNS overnight). 7-day grace for past_due.
        if ($err = PanelDnsResellerLicenceCheck::gateOrError($this->api, PanelDnsResellerLicenceCheck::REQUIRED_MODULE_RESELLER)) {
            return $err;
        }

        $limits = $this->limits();

        if ($existing = $this->subClientId()) {
            // Already linked (a re-run of Create, or an admin-entered sub-client id):
            // re-activate it with this product's limits.
            $resp = $this->api->patchSubClient($existing, ['status' => 'active'] + $limits);
            if ($resp['ok']) {
                $this->setSubClientId($existing); // SYNC-ID-01: an id typed by hand gets its Username copy
                PanelDnsResellerDriftSync::clearSuspendedMarker((int) ($this->params['serviceid'] ?? 0));
                return 'success';
            }
            if ((int) $resp['status'] !== 404) {
                return $resp['error'] ?: 'Re-activating the existing sub-client failed.';
            }
            // CREATE-STALE-01: the stored id no longer exists in this org — provision anew.
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'createAccount:stale-id', ['sub_client_id' => $existing], 'not found upstream; creating a new sub-client', '');
            }
        }

        // GDPR-LEGAL-01: stamp consent at provisioning time so WHMCS-created
        // sub-clients are covered from the moment of account creation. Soft-fail: an
        // empty version just omits terms_version.
        $legalVersion = $this->api->getLegalVersion();

        $clientsDetails = (array) ($this->params['clientsdetails'] ?? []);
        $payload = self::createPayload($clientsDetails, $limits, $legalVersion);

        $resp = $this->api->createSubClient($payload);

        if (!$resp['ok']) {
            // DUP-EMAIL-01: PanelDNS requires the email to be unique per org; a second
            // service for the same client gets 422 {errors: {email: ["… already been taken."]}}.
            // NO-EMAIL-LINK-02 (v1.9.4): this always fails provisioning — it never links.
            if ((int) $resp['status'] === 422 && isset($resp['errors']['email']) && $payload['email'] !== '') {
                return $this->createSecondService($payload)
                    ?? $this->handleDuplicateEmail($payload['email'], (string) $resp['error']);
            }
            return $resp['error'] ?: 'CreateSubClient failed.';
        }

        $newId = (int) ($resp['data']['id'] ?? 0);
        if ($newId <= 0) return 'CreateSubClient succeeded but no id returned.';

        $this->setSubClientId($newId);
        PanelDnsResellerDriftSync::clearSuspendedMarker((int) ($this->params['serviceid'] ?? 0));
        $this->afterProvision($newId, false);
        return 'success';
    }

    /**
     * SECOND-SERVICE-01 (v1.10.0): the email is taken, and this same WHMCS client has another
     * live service of this module on this server. Make a second PanelDNS account for the same
     * customer. It has its own domains and limits, no password, and opens only through WHMCS.
     *
     * The WHMCS client id decides, never the email: the first account is the one stored on the
     * client's own service, in Dedicated IP, which only staff can edit (NO-EMAIL-LINK-03).
     * PanelDNS checks that it is one of this token's organisation, and gives the new account
     * nothing of the first but its address.
     *
     * @param array $payload createPayload(), as it was refused
     * @return string|null 'success' or an error; null when it does not apply here, so that the
     *   duplicate email is reported as before
     */
    private function createSecondService(array $payload): ?string
    {
        $serviceId = (int) ($this->params['serviceid'] ?? 0);
        $first     = $serviceId > 0 ? $this->firstSubClientOfClient($serviceId) : null;
        if ($first === null) return null;

        $resp = $this->api->get("/api/v1/sub-clients/{$first}");
        if (!$resp['ok']) {
            return (int) $resp['status'] === 404 ? null
                : 'Looking up this client\'s first DNS service in PanelDNS failed: ' . ($resp['error'] ?: 'no answer') . ' Run Create again.';
        }
        // A PanelDNS that does not know second services does not name the field.
        if (!is_array($resp['data']) || !array_key_exists('same_client_as_sub_client_id', $resp['data'])) return null;
        $same = [$first, PanelDnsResellerHooks::parseId($resp['data']['same_client_as_sub_client_id']) ?? $first];

        // The service's number is in the name, to tell the two apart, and to find an account
        // that an earlier attempt made when its answer never arrived.
        $tag = "(service #{$serviceId})";
        unset($payload['email']);
        $payload = ['name' => mb_substr($payload['name'], 0, 127 - strlen($tag)) . ' ' . $tag, 'same_client_as_sub_client_id' => $first] + $payload;

        [$newId, $problem] = $this->unusedSecondAccount($tag, $same, $serviceId);
        if ($problem !== null) return $problem;
        if ($newId !== null) {
            $resp = $this->api->patchSubClient($newId, ['status' => 'active', 'zone_limit' => $payload['zone_limit'], 'max_records' => $payload['max_records']]);
            if (!$resp['ok']) return $resp['error'] ?: 'Re-activating the existing sub-client failed.';
        } else {
            $resp = $this->api->createSubClient($payload);
            if (PanelDnsResellerApi::reason($resp) === 'same_client_unavailable') return null;
            $newId = $resp['ok'] ? PanelDnsResellerHooks::parseId($resp['data']['id'] ?? null) : null;
            if ($newId === null && ($resp['ok'] || (int) $resp['status'] === 0 || (int) $resp['status'] >= 500)) {
                return 'PanelDNS gave no clear answer, so the account of this second DNS service may or may not exist. '
                    . 'Run Create again: it looks for that account first.';
            }
            if ($newId === null) return $resp['error'] ?: 'CreateSubClient failed.';
        }

        // Straight away: until the id is stored, nothing in WHMCS knows this account.
        if (!$this->setSubClientId($newId)) {
            return "PanelDNS sub-client #{$newId} was made for this service, but WHMCS could not save its id. "
                . "Enter {$newId} in this service's Dedicated IP field and run Create again.";
        }
        PanelDnsResellerDriftSync::clearSuspendedMarker($serviceId);
        $this->afterProvision($newId, true);
        return 'success';
    }

    /**
     * The sub-client of this WHMCS client's oldest other live service of this module on this
     * same WHMCS server, so of the same API token.
     */
    private function firstSubClientOfClient(int $serviceId): ?int
    {
        $userId   = (int) ($this->params['userid'] ?? 0);
        $serverId = (int) ($this->params['serverid'] ?? 0);
        if ($userId <= 0 || $serverId <= 0) return null;

        $rows = \WHMCS\Database\Capsule::table('tblhosting')
            ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
            ->where('tblhosting.userid', $userId)
            ->where('tblhosting.server', $serverId)
            ->where('tblhosting.id', '!=', $serviceId)
            ->whereIn('tblproducts.servertype', PanelDnsResellerHooks::SERVERTYPES)
            ->whereIn('tblhosting.domainstatus', ['Active', 'Suspended'])
            ->orderBy('tblhosting.id')
            ->select(['tblhosting.id', 'tblhosting.dedicatedip'])
            ->get()
            ->all();
        foreach ($rows as $row) {
            $id = PanelDnsResellerHooks::parseId($row->dedicatedip ?? null);
            if ($id !== null) return $id;
        }
        return null;
    }

    /**
     * An account an earlier Create made for this service without WHMCS getting its id: with
     * this service's number in its name, of the same customer, and on no WHMCS service.
     *
     * @param list<int> $same what same_client_as_sub_client_id may be
     * @return array{0:?int, 1:?string} the id, and why it could not be looked up
     */
    private function unusedSecondAccount(string $tag, array $same, int $serviceId): array
    {
        $resp = $this->api->getAllPages('/api/v1/sub-clients', ['search' => $tag], 5);
        if (!$resp['ok'] || $resp['truncated']) {
            return [null, 'PanelDNS could not be asked whether this second DNS service has an account already: '
                . ($resp['error'] ?? 'too many results') . ' Nothing was made. Run Create again.'];
        }
        foreach ($resp['data'] as $sc) {
            if (!is_array($sc) || !str_ends_with((string) ($sc['name'] ?? ''), $tag)) continue;
            $id = PanelDnsResellerHooks::parseId($sc['id'] ?? null);
            $of = PanelDnsResellerHooks::parseId($sc['same_client_as_sub_client_id'] ?? null);
            if ($id === null || $of === null || !in_array($of, $same, true)) continue;
            if (self::linkedServices($id, $serviceId, '') === []) return [$id, null];
        }
        return [null, null];
    }

    /**
     * Service notes + welcome email, after a sub-client is created or re-linked.
     *
     * @param bool $second SECOND-SERVICE-01: it opens only by a sign-in link
     */
    private function afterProvision(int $subClientId, bool $second): void
    {
        // NS-NOTES-01: write the assigned nameservers into the WHMCS service
        // notes so support staff can see them without logging into PanelDNS.
        $this->writeNameserversToServiceNotes();
        $this->addOrderedDomain($subClientId);

        if (self::yes($this->params['configoption3'] ?? null, true)) {
            // WELCOME-LINK-01: a missing template or failed send never fails the order, but
            // staff are told. Up to 1.9.9 the customer got nothing and nobody knew.
            $problem = $this->sendWelcomeEmail($second);
            if ($problem !== null && function_exists('logActivity')) {
                logActivity('PanelDNS: service #' . (int) ($this->params['serviceid'] ?? 0) . ' was created. '
                    . $problem, (int) ($this->params['userid'] ?? 0));
            }
        }
    }

    /**
     * ORDER-DOMAIN-01 (v1.10.0): add the domain of a new order straight away, when the
     * product's "Add New Domains Automatically" is on and the domain is already Active
     * on this client's account. A domain registered or transferred later is added by the
     * domain hooks (DOMAIN-01).
     *
     * The order's Domain field is typed by the customer and proves nothing (ZONE-OWN-05);
     * the Active tbldomains row does. Never fails provisioning.
     */
    private function addOrderedDomain(int $subClientId): void
    {
        $domain = strtolower(trim((string) ($this->params['domain'] ?? '')));
        $userId = (int) ($this->params['userid'] ?? 0);
        if ($domain === '' || $userId <= 0 || !PanelDnsResellerHooks::isYes($this->params['configoption9'] ?? '')) {
            return;
        }
        try {
            if (!in_array('Active', PanelDnsResellerHooks::clientDomainStatuses($userId, $domain), true)) return;

            $resp = PanelDnsResellerHooks::createZone($this->api, $domain, $subClientId, self::zoneOptions($this->params));
            if (!($resp['ok'] ?? false)) {
                logActivity("PanelDNS: adding {$domain} for the new service #" . (int) ($this->params['serviceid'] ?? 0)
                    . ' failed: ' . substr((string) ($resp['error'] ?? 'unknown'), 0, 200), $userId);
            }
        } catch (\Throwable $e) {
            logActivity('PanelDNS: adding the ordered domain failed (' . get_class($e) . ')', $userId);
        }
    }

    /** The product settings PanelDnsResellerHooks::createZone() needs, from module params. */
    public static function zoneOptions(array $params): array
    {
        return [
            'dns_server_id'   => $params['configoption14'] ?? '',
            'default_records' => $params['configoption15'] ?? '',
            'service_id'      => (int) ($params['serviceid'] ?? 0),
            'user_id'         => (int) ($params['userid'] ?? 0),
        ];
    }

    /**
     * DUP-EMAIL-01: CreateAccount got "email already taken". Explain it to the admin.
     *
     * NO-EMAIL-LINK-02 (v1.9.4): this never links, re-activates or otherwise adopts the
     * existing sub-client — it only returns a message, and CreateAccount fails. WHMCS
     * does not verify client email addresses, so an email match proves nothing about
     * who owns the sub-client. Up to 1.9.3 a match was linked automatically when the
     * sub-client's id sat on a terminated service of the same WHMCS client; that id
     * could itself have been linked by email (Bulk Sync, NO-EMAIL-LINK-01), so a
     * mis-link the admin had cancelled came straight back on the next order. The
     * lookup below only finds the candidate so the message can name it; linking is a
     * per-service admin step (enter the id in Dedicated IP and run Create).
     */
    private function handleDuplicateEmail(string $email, string $originalError): string
    {
        $found = $this->api->findSubClientByEmail($email);
        if (!$found['ok']) {
            return 'PanelDNS already has a sub-client with this email, but looking it up failed: '
                . ($found['error'] ?? 'unknown error');
        }
        $sc = $found['sub_client'];
        if ($sc === null) {
            return $originalError; // the 422 was about something else (e.g. a malformed address)
        }
        $scId = (int) ($sc['id'] ?? 0);
        if ($scId <= 0) {
            return 'PanelDNS already has a sub-client with this email, but returned no id for it.';
        }

        // The list is already scoped to the token's org; check the org id as well so a
        // sub-client from another org can never be linked.
        $org   = $this->orgSummary();
        $orgId = (int) ($org['org']['id'] ?? 0);
        if ($orgId <= 0 || (int) ($sc['org_id'] ?? 0) !== $orgId) {
            return "PanelDNS sub-client #{$scId} has this email but could not be confirmed as belonging to "
                . "this server's organisation. It was not linked.";
        }

        try {
            $links = self::linkedServices($scId, (int) ($this->params['serviceid'] ?? 0), (string) ($this->params['serverhostname'] ?? ''));
        } catch (\Throwable $e) {
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'createAccount:dup-email:db', [], get_class($e), '');
            }
            return "PanelDNS sub-client #{$scId} already has this email; checking which WHMCS service uses it failed (see module log). Not linked.";
        }

        $userId = (int) ($this->params['userid']
            ?? $this->params['clientsdetails']['userid']
            ?? $this->params['clientsdetails']['id']
            ?? 0);

        return self::duplicateEmailMessage(self::duplicateEmailDecision($links, $userId), $scId);
    }

    /**
     * Other paneldnsreseller services (on the same PanelDNS host) whose dedicatedip is
     * this sub-client id.
     *
     * @return array<int,object> rows with ->id, ->userid, ->domainstatus, ->notes
     */
    private static function linkedServices(int $subClientId, int $excludeServiceId, string $hostname): array
    {
        $q = \WHMCS\Database\Capsule::table('tblhosting')
            ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
            ->join('tblservers', 'tblhosting.server', '=', 'tblservers.id')
            ->whereIn('tblproducts.servertype', PanelDnsResellerHooks::SERVERTYPES)
            ->where('tblhosting.dedicatedip', (string) $subClientId)
            ->where('tblhosting.id', '!=', $excludeServiceId);
        if ($hostname !== '') {
            $q = $q->where('tblservers.hostname', $hostname);
        }
        return $q->select(['tblhosting.id', 'tblhosting.userid', 'tblhosting.domainstatus', 'tblhosting.notes'])
            ->get()
            ->all();
    }

    /**
     * Pure classification for DUP-EMAIL-01 — which message handleDuplicateEmail() shows.
     * NO-EMAIL-LINK-02 (v1.9.4): only a reason; nothing here can lead to a link.
     *
     * @param array<int,object|array> $links  other services linked to the sub-client
     * @return array{reason:string, service_id:?int}
     * @internal public for unit tests.
     */
    public static function duplicateEmailDecision(array $links, int $currentUserId): array
    {
        $ended = ['Terminated', 'Cancelled', 'Fraud'];
        $sameClient = fn (object $l): bool => $currentUserId > 0 && (int) $l->userid === $currentUserId;

        foreach ($links as $l) {
            $l = (object) $l;
            if (!in_array((string) $l->domainstatus, $ended, true)) {
                return [
                    'reason'     => $sameClient($l) ? 'in_use_same_client' : 'in_use_other_client',
                    'service_id' => (int) $l->id,
                ];
            }
        }
        foreach ($links as $l) {
            $l = (object) $l;
            if (!$sameClient($l)) {
                return ['reason' => 'other_client', 'service_id' => (int) $l->id];
            }
        }

        if ($links === []) {
            return ['reason' => 'unlinked', 'service_id' => null];
        }
        $first = (object) reset($links);
        return ['reason' => 'same_client_terminated', 'service_id' => (int) $first->id];
    }

    /** @internal public for unit tests. */
    public static function duplicateEmailMessage(array $decision, int $subClientId): string
    {
        $svc = (int) ($decision['service_id'] ?? 0);
        $notLinked = 'It was not linked automatically, because WHMCS does not verify client email addresses and a matching email does not prove this client owns it.';
        $manual = "If you have confirmed this client owns it, enter {$subClientId} in this service's Dedicated IP field and run Create again.";
        return match ($decision['reason']) {
            'in_use_same_client' => "This client already has a PanelDNS account (sub-client #{$subClientId}) on service #{$svc}. "
                . 'PanelDNS allows one sub-client per email address in an organisation, so this second service cannot get its own. '
                . "Upgrade service #{$svc} instead, or cancel this order.",
            'in_use_other_client' => "PanelDNS sub-client #{$subClientId} has this email and is linked to service #{$svc} of another WHMCS client. "
                . 'It was not linked. Resolve the duplicate client email in WHMCS first.',
            'same_client_terminated' => "PanelDNS sub-client #{$subClientId} has this email and was used by this client's terminated service #{$svc}. "
                . $notLinked . ' ' . $manual,
            'other_client' => "PanelDNS sub-client #{$subClientId} has this email but was last used by service #{$svc} of another WHMCS client. "
                . $notLinked . ' ' . $manual,
            default => "PanelDNS already has a sub-client with this email (#{$subClientId}) and no WHMCS service is linked to it. "
                . $notLinked . ' ' . $manual,
        };
    }

    public function suspendAccount(): string
    {
        $id = $this->subClientId();
        if (!$id) return 'No sub-client id.';
        $resp = $this->api->patchSubClient($id, ['status' => 'suspended']);
        return $resp['ok'] ? $this->decidedByWhmcs() : ($resp['error'] ?: 'Suspend failed.');
    }

    public function unsuspendAccount(): string
    {
        $id = $this->subClientId();
        if (!$id) return 'No sub-client id.';
        $resp = $this->api->patchSubClient($id, ['status' => 'active']);
        return $resp['ok'] ? $this->decidedByWhmcs() : ($resp['error'] ?: 'Unsuspend failed.');
    }

    /** DRIFT-MARK-01: WHMCS ran the command itself, so the service's status is its own decision again. */
    private function decidedByWhmcs(): string
    {
        PanelDnsResellerDriftSync::clearSuspendedMarker((int) ($this->params['serviceid'] ?? 0));
        return 'success';
    }

    public function terminateAccount(): string
    {
        $id = $this->subClientId();
        if (!$id) return 'success';

        // FIX-L4: clamp grace period to prevent absurdly large values (e.g. 9999 days).
        $graceDays = min(365, max(0, (int) ($this->params['configoption11'] ?? 0)));

        if ($graceDays > 0) {
            // GRACE-01: suspend instead of delete. DailyCronJob processes the
            // actual deletion once the deadline passes. Terminated WHMCS services
            // are excluded from PanelDnsResellerDriftSync so the suspension is not reversed.
            // TERM-ZONES-02: the zones are deleted with the sub-client (server-side) when
            // the period ends. Until then they keep resolving: the reseller API has no call
            // that takes a sub-client's zones offline without deleting them.
            $resp = $this->api->patchSubClient($id, ['status' => 'suspended']);
            if (!$resp['ok']) return $resp['error'] ?: 'Grace-period suspend failed.';

            $deadline  = date('Y-m-d', strtotime("+{$graceDays} days"));
            $serviceId = (int) ($this->params['serviceid'] ?? 0);
            try {
                $notes = (string) \WHMCS\Database\Capsule::table('tblhosting')->where('id', $serviceId)->value('notes');
                // GRACE-05 (v1.9.3): append the marker instead of overwriting the notes.
                \WHMCS\Database\Capsule::table('tblhosting')
                    ->where('id', $serviceId)
                    ->update(['notes' => PanelDnsResellerHooks::withGraceMarker($notes, $deadline)]);
            } catch (\Throwable $e) { /* swallow — grace still applied in PanelDNS */ }
            return $this->decidedByWhmcs();
        }

        // TERM-ZONES-02 (v1.9.7): one call. Since PanelDNS 3.106.1, DELETE /sub-clients/{id}
        // deletes the sub-client's zones itself (provider delete, purge, audit) and keeps
        // Panel Sync zones, which go back to the org instead of being deleted from DNS. The
        // 1.9.6 loop (TERM-ZONES-01) listed and deleted every zone first, so it deleted the
        // Panel Sync zones the server deliberately keeps. If a zone cannot be deleted the
        // server keeps the sub-client and answers 502, so Terminate fails and can be re-run.
        $resp = $this->api->deleteSubClient($id);
        if ((int) $resp['status'] === 404) return $this->decidedByWhmcs(); // already gone
        if (!$resp['ok']) {
            return 'PanelDNS: sub-client #' . $id . ' was not deleted: '
                . ($resp['error'] ?: 'Terminate failed.') . ' Run Terminate again.';
        }
        PanelDnsResellerHooks::logSubClientDeleted($id, $resp, 'service #' . (int) ($this->params['serviceid'] ?? 0));
        return $this->decidedByWhmcs();
    }

    public function changePackage(): string
    {
        $id = $this->subClientId();
        if (!$id) return 'No sub-client id.';

        $resp = $this->api->patchSubClient($id, $this->limits());
        return $resp['ok'] ? 'success' : ($resp['error'] ?: 'ChangePackage failed.');
    }

    /** SETUP-CHECK-01: without these no account can be created or changed. */
    const SCOPES_NEEDED = ['sub_clients:read', 'sub_clients:write'];

    /** SETUP-CHECK-01: scope => what does not work without it. */
    const SCOPES_USED = [
        'zones:read'    => 'customers cannot see their domains',
        'zones:write'   => 'customers cannot add, delete or import a domain',
        'records:read'  => 'customers cannot see their records',
        'records:write' => 'customers cannot change their records',
    ];

    /** SETUP-CHECK-01: warn this many days before the token expires. */
    const TOKEN_WARN_DAYS = 14;

    /**
     * TESTCONN-01 / SETUP-CHECK-01 (v1.10.0): Test Connection on the server page.
     *
     * Fails only for what stops the module working. The rest (days left, no default DNS
     * server, no email template) is in `error` too, with success true, and in the
     * Activity Log, because WHMCS may show only "successful" then.
     *
     * @return array{success: bool, error: string}
     */
    public static function testServerConnection(array $params): array
    {
        $r = self::setupReport($params);
        if ($r['problems'] !== []) {
            return ['success' => false, 'error' => implode(' ', array_merge($r['problems'], $r['notes'], $r['info']))];
        }
        if ($r['notes'] !== [] && function_exists('logActivity')) {
            logActivity('PanelDNS: Test Connection succeeded. ' . implode(' ', $r['notes']));
        }
        return ['success' => true, 'error' => implode(' ', array_merge($r['notes'], $r['info']))];
    }

    /** The per-service "Check Setup" button: 'success' when there is nothing to fix. */
    public static function checkSetup(array $params): string
    {
        $r = self::setupReport($params);
        if ($r['problems'] !== []) {
            return implode(' ', array_merge($r['problems'], $r['notes'], $r['info']));
        }
        return $r['notes'] === [] ? 'success' : 'Connected. Please check: ' . implode(' ', array_merge($r['notes'], $r['info']));
    }

    /**
     * SETUP-CHECK-01: what is wrong with this server's setup.
     *
     * @return array{problems: list<string>, notes: list<string>, info: list<string>} problems stop
     *   the module, notes need attention, info is only for reading
     */
    private static function setupReport(array $params): array
    {
        try {
            $api = self::buildApi($params);
        } catch (\Throwable $e) {
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'error:testConnection', [], get_class($e) . ': ' . $e->getMessage(), '');
            }
            return ['problems' => [$e->getMessage() === self::KEY_UNREADABLE
                ? self::MSG_KEY_UNREADABLE
                : 'The server hostname cannot be used: it does not resolve to a public address.'], 'notes' => [], 'info' => []];
        }

        $sum = $api->summary();
        if (!$sum['ok']) {
            // FIX-M11/FIX-M2: log the real error but return a generic message to WHMCS UI.
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'testConnection:fail', [], $sum['error'] ?? '', '');
            }
            $status = (int) $sum['status'];
            return ['problems' => [match (true) {
                $status === 429 => (string) $sum['error'],
                $status === 0   => 'PanelDNS did not answer. Check the hostname, the port and that SSL is ticked; the module log has the details.',
                $status === 401 => 'Authentication failed. The API token is wrong, expired or deleted. Check the module log for details.',
                default         => 'Authentication failed. Check the module log for details.',
            }], 'notes' => [], 'info' => []];
        }

        $report = self::tokenReport($api->tokenInfo(), trim((string) ($params['configoption14'] ?? '')) !== '');
        if (PanelDnsResellerWelcomeMail::templateExists() === false) {
            $report['notes'][] = 'The email template "' . PanelDnsResellerWelcomeMail::TEMPLATE_RESELLER
                . '" does not exist, so no welcome email is sent (INSTALL.md, Step 5).';
        }
        return $report;
    }

    /**
     * SETUP-CHECK-01: GET /api/v1/token turned into problems and notes. An older PanelDNS
     * answers 404: nothing to say, the connection itself works.
     *
     * @return array{problems: list<string>, notes: list<string>, info: list<string>}
     * @internal public for unit tests.
     */
    public static function tokenReport(array $resp, bool $productHasServer = false): array
    {
        $problems = [];
        $notes    = [];
        $info     = [];
        $t        = ($resp['ok'] ?? false) && is_array($resp['data'] ?? null) ? $resp['data'] : null;
        if ($t === null) {
            return ['problems' => [], 'notes' => [], 'info' => []];
        }

        if (!empty($t['restricted'])) {
            $problems[] = 'This API token is limited to selected domains, so it cannot create customer accounts. Create a token without that limit.';
        } elseif (is_array($t['scopes'] ?? null)) {
            $has     = array_map('strval', $t['scopes']);
            $missing = in_array('*', $has, true)
                ? [] : array_values(array_diff(array_merge(self::SCOPES_NEEDED, array_keys(self::SCOPES_USED)), $has));
            $needed  = array_values(array_intersect($missing, self::SCOPES_NEEDED));
            if ($needed !== []) {
                $problems[] = 'The API token is missing scopes the module cannot work without: ' . implode(', ', $needed) . '.';
            }
            foreach (array_diff($missing, $needed) as $scope) {
                $notes[] = "The API token is missing the scope {$scope}: " . self::SCOPES_USED[$scope] . '.';
            }
        }

        if (is_numeric($t['days_left'] ?? null)) {
            $days = (int) $t['days_left'];
            if ($days <= self::TOKEN_WARN_DAYS) {
                $when    = $days < 1 ? 'today' : "in {$days} day" . ($days === 1 ? '' : 's');
                $notes[] = "The API token expires {$when}. Everything stops then: create a new token and put it in the Access Hash.";
            } else {
                $info[] = "The API token has {$days} days left.";
            }
        }

        if (array_key_exists('default_dns_server', $t) && $t['default_dns_server'] === null && !$productHasServer) {
            $notes[] = 'PanelDNS has no default DNS server for new zones, so new domains will not work. Set one in PanelDNS, or enter a "DNS Server ID" on the product.';
        }
        return ['problems' => $problems, 'notes' => $notes, 'info' => $info];
    }

    /**
     * RESYNC-01 (v1.10.0): the "Resync Status" button compares this service with its
     * sub-client now, by the rules of the daily drift sync, and reads the counts and limits
     * again. Up to 1.9.9 it only emptied a one-minute cache.
     */
    public function resyncStatus(): string
    {
        $id = $this->subClientId();
        if (!$id) return self::STAFF_RUN_CREATE;

        $result = PanelDnsResellerDriftSync::runOne((int) ($this->params['serviceid'] ?? 0));
        foreach (['paneldns-sub-summary:', 'paneldns-client-sub-summary:', 'paneldns-sub-limits:'] as $key) {
            self::cachePut($key . $id, null, 1);
        }
        // SEC-H8: never return raw API error strings — already logged by PanelDnsResellerApi::logCall()
        return match ($result) {
            'none', 'fixed' => 'success',
            'reported'      => 'WHMCS and PanelDNS show a different status for this customer, and nothing was changed. The WHMCS Activity Log says what to check.',
            'not_found'     => "PanelDNS has no sub-client {$id} for this API token. Check the Dedicated IP field and the server's Access Hash.",
            'rate_limited'  => 'PanelDNS is busy. Try again in a minute.',
            'auth'          => self::STAFF_SCOPE_HELP,
            'no_key'        => self::MSG_KEY_UNREADABLE,
            'skip'          => 'There is nothing to compare: this service has ended, or its server cannot be used. Run Check Setup.',
            default         => 'Resync failed. See module log for details.',
        };
    }

    const STAFF_RUN_CREATE = 'Not set up in PanelDNS yet. Run Create under Module Commands.';

    /** ADMIN-TAB-01: a refused token, and what to do about it. */
    const STAFF_SCOPE_HELP = 'PanelDNS refused the API token: it is wrong, has expired, or is missing the scope sub_clients:read.'
        . " In PanelDNS create a token with the scopes listed in INSTALL.md, put it in the server's Access Hash and save.";

    /**
     * ServiceSingleSignOn / client SSO: mint a portal token and return a redirect URL.
     * Called by WHMCS when the client clicks "Open DNS control panel" on their service page,
     * and also by the clientArea() 'sso' action for the in-template portal button.
     *
     * @return array{success: bool, redirectTo?: string, errorMsg?: string}
     */
    public static function clientSso(array $params): array
    {
        // LANG-01: staff use this button too; they read English.
        if (PanelDnsResellerLang::inClientArea()) PanelDnsResellerLang::forClient($params, (int) ($params['userid'] ?? 0));
        try {
            $svc = new self($params);
            $id  = $svc->subClientId();
            if (!$id) {
                return ['success' => false, 'errorMsg' => PanelDnsResellerLang::t('not_ready')];
            }
            $resp = $svc->api->mintSubClientSsoToken($id);
            if (!$resp['ok'] || empty($resp['data']['login_url'])) {
                // ERR-LEAK-01 (v1.9.6): the client sees this; no 0/5xx detail.
                return ['success' => false, 'errorMsg' => PanelDnsEmbeddedDnsManager::clientError($resp, PanelDnsResellerLang::t('login_failed'), 'clientSso')];
            }
            // SSO-REDIRECT-01 (v1.9.3): WHMCS reads the target from 'redirectTo'
            // (developers.whmcs.com/provisioning-modules/single-sign-on/). Up to 1.9.2 this
            // returned 'redirectUrl', so the Login buttons never redirected.
            return ['success' => true, 'redirectTo' => (string) $resp['data']['login_url']];
        } catch (\Throwable $e) {
            // FIX-C2: redact exception detail from SSO error message.
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'error:clientSso', [], get_class($e) . ': ' . $e->getMessage(), '');
            }
            return ['success' => false, 'errorMsg' => PanelDnsResellerLang::t('login_failed')];
        }
    }

    /**
     * LANG-01: a button text that WHMCS shows beside its own. In the client area it is
     * in the language of the signed-in client; for staff it is English.
     */
    public static function buttonText(string $key): string
    {
        try {
            if (PanelDnsResellerLang::inClientArea() && class_exists('\\WHMCS\\Authentication\\CurrentUser')) {
                $client = (new \WHMCS\Authentication\CurrentUser())->client();
                if ($client) PanelDnsResellerLang::forClient([], (int) $client->id);
            }
        } catch (\Throwable $e) {
            // English
        }
        return PanelDnsResellerLang::t($key);
    }

    /**
     * USAGE-SRV-01: UsageUpdate for one WHMCS server.
     *
     * WHMCS calls UsageUpdate once a day per server, with server details only (no service,
     * no model), and ignores the return value: the module writes tblhosting itself
     * (developers.whmcs.com/provisioning-modules/usage-update). Up to 1.9.9 this read a
     * service id that was never there and returned an array, so it did nothing.
     *
     * USAGE-OPTIN-01: zones and records are counts, but WHMCS labels these columns
     * MB, bills them on a product with overage billing, and other tools read them as disk
     * and bandwidth. So a service is written only when its product ticks "Report Counts as
     * Disk/Bandwidth Usage" (configoption13, off by default), and never when the product's
     * overage billing is, or may be, on (usageWanted()). With nothing to write, no API call
     * is made.
     *
     * One summary call per service: no usage is documented on the sub-client list. The calls are
     * paced (USAGE_PACE_MICROSECONDS), at most USAGE_MAX_PER_RUN per run (usageBatch()).
     */
    public static function usageUpdate(array $params): void
    {
        try {
            $serverId = (int) ($params['serverid'] ?? 0);
            if ($serverId <= 0) return;

            $rows = \WHMCS\Database\Capsule::table('tblhosting')
                ->join('tblproducts', 'tblhosting.packageid', '=', 'tblproducts.id')
                ->where('tblhosting.server', $serverId)
                ->whereIn('tblproducts.servertype', PanelDnsResellerHooks::SERVERTYPES)
                ->whereIn('tblhosting.domainstatus', ['Active', 'Suspended'])
                ->select(
                    'tblhosting.id as service_id',
                    'tblhosting.dedicatedip as paneldns_id',
                    'tblproducts.configoption13 as report_usage',
                    'tblproducts.overagesenabled as overages'
                )
                ->orderBy('tblhosting.id', 'asc')
                ->get()
                ->all();

            $wanted  = [];
            $overage = 0;
            foreach ($rows as $row) {
                if (!self::usageOptedIn($row)) continue;
                if (!self::usageWanted($row)) { $overage++; continue; }
                // ID-STRICT-01: an IP address in Dedicated IP is not an id.
                if (PanelDnsResellerHooks::parseId($row->paneldns_id ?? null) !== null) $wanted[] = $row;
            }
            if ($overage > 0) {
                self::usageLog($serverId, "{$overage} service(s) skipped: overage billing is on for their product"
                    . ' (or its setting could not be read as off), and PanelDNS counts must not be billed as MB.');
            }
            if ($wanted === []) return;

            $batch = self::usageBatch($wanted, self::USAGE_MAX_PER_RUN, intdiv(time(), 86400));
            $api   = self::buildApi($params);
        } catch (\Throwable $e) {
            // Class only: the message may carry SQL or a hostname. Never throw into WHMCS's
            // loop over servers.
            self::usageLog((int) ($params['serverid'] ?? 0), 'failed (' . get_class($e) . '). Nothing was written.');
            return;
        }

        $written = $failed = $unreachable = 0;
        $stopped = '';
        foreach ($batch as $i => $row) {
            try {
                if ($i > 0) {
                    self::usagePause();
                }
                $resp   = $api->subClientSummary((int) PanelDnsResellerHooks::parseId($row->paneldns_id));
                $status = (int) ($resp['status'] ?? 0);

                if (!$resp['ok']) {
                    $failed++;
                    if (in_array($status, [401, 403, 429], true)) {
                        $stopped = " Stopped early: PanelDNS answered HTTP {$status}.";
                        break;
                    }
                    // Each timeout costs up to 15 seconds: do not try a dead server 150 times.
                    $unreachable = $status === 0 ? $unreachable + 1 : 0;
                    if ($unreachable >= self::USAGE_MAX_UNREACHABLE) {
                        $stopped = ' Stopped early: PanelDNS could not be reached.';
                        break;
                    }
                    continue;
                }
                $unreachable = 0;

                $columns = self::usageColumns(is_array($resp['data']) ? $resp['data'] : []);
                if ($columns === []) { $failed++; continue; } // no reading is not a reading of 0

                \WHMCS\Database\Capsule::table('tblhosting')
                    ->where('id', (int) $row->service_id)
                    ->update($columns + ['lastupdate' => date('Y-m-d H:i:s')]);
                $written++;
            } catch (\Throwable $e) {
                $failed++; // one service must not stop the rest
            }
        }

        if ($failed > 0 || $stopped !== '') {
            self::usageLog($serverId, "{$written} service(s) updated, {$failed} failed and left as they were."
                . $stopped . ' See the module log.');
        }
    }

    /**
     * USAGE-OPTIN-01: may counts be written for this service? Only with overage billing off,
     * which WHMCS stores as an empty tblproducts.overagesenabled. Anything else counts as on,
     * '0' included: WHMCS has billed overages on products holding '0'
     * (whmcs.community/topic/295810). A missing value is not proof either.
     *
     * @internal public for unit tests
     */
    public static function usageWanted(object $row): bool
    {
        return self::usageOptedIn($row)
            && isset($row->overages) && trim((string) $row->overages) === '';
    }

    /**
     * USAGE-SRV-01: at most $max services per run; a larger server is covered in turn, a
     * further slice each day, so a service that always fails cannot hold up the others.
     *
     * @param list<object> $rows
     * @return list<object>
     * @internal public for unit tests
     */
    public static function usageBatch(array $rows, int $max, int $day): array
    {
        $n = count($rows);
        if ($n <= $max) return $rows;
        $offset = ($day * $max) % $n;
        return array_slice(array_merge(array_slice($rows, $offset), array_slice($rows, 0, $offset)), 0, $max);
    }

    /**
     * USAGE-SRV-01: the tblhosting columns for a summary. Zones go to disk, records to
     * bandwidth. A count that is missing or not a number is left out with its limit, so a
     * failed reading never becomes 0. A limit of null is unlimited, which WHMCS stores as 0;
     * an absent limit is left out.
     *
     * @return array<string,int> empty when there was no usable reading
     * @internal public for unit tests
     */
    public static function usageColumns(array $summary): array
    {
        $usage  = is_array($summary['usage'] ?? null) ? $summary['usage'] : [];
        $limits = is_array($summary['limits'] ?? null) ? $summary['limits'] : [];
        $count  = static fn ($v): ?int => is_numeric($v) && $v >= 0 ? (int) $v : null;

        $out = [];
        foreach ([['disk', 'zones', 'zones'], ['bw', 'records', 'records']] as [$column, $used, $limit]) {
            $n = $count($usage[$used] ?? null);
            if ($n === null) continue;
            $out[$column . 'usage'] = $n;
            if (!array_key_exists($limit, $limits)) continue;
            $max = $limits[$limit] === null ? 0 : $count($limits[$limit]);
            if ($max !== null) $out[$column . 'limit'] = $max;
        }
        return $out;
    }

    /** @internal the wait between two calls of UsageUpdate and of the usage metrics */
    public static function usagePause(): void
    {
        self::$usagePause !== null ? (self::$usagePause)() : usleep(self::USAGE_PACE_MICROSECONDS);
    }

    /** @internal METRICS-01: buildApi() for PanelDnsResellerMetrics */
    public static function apiFor(array $params): PanelDnsResellerApi
    {
        return self::buildApi($params);
    }

    private static function usageLog(int $serverId, string $msg): void
    {
        if (function_exists('logActivity')) {
            logActivity("PanelDNS usage update, server #{$serverId}: " . $msg);
        }
    }

    /** USAGE-OPTIN-01: the product's "Report Counts as Disk/Bandwidth Usage" (configoption13). */
    private static function usageOptedIn(object $row): bool
    {
        return PanelDnsResellerHooks::isYes($row->report_usage ?? '');
    }

    /**
     * ADMIN-SSO-01 (v1.10.0): the button on a server in the server list. WHMCS documents
     * AdminSingleSignOn as the way into the *server's* panel and passes the server's details,
     * no service (https://developers.whmcs.com/provisioning-modules/single-sign-on/), so
     * this opens the reseller's own PanelDNS dashboard, where staff sign in themselves:
     * PanelDNS issues no login link for a staff account. Up to 1.9.9 it looked for a customer
     * and always answered "Service not provisioned yet." Logging in to a customer's service
     * is ServiceSingleSignOn, which WHMCS shows staff on the service page.
     *
     * @return array{success: bool, redirectTo?: string, errorMsg?: string}
     */
    public static function adminSso(array $params): array
    {
        $url = self::dashboardUrl($params);
        return $url === ''
            ? ['success' => false, 'errorMsg' => 'Enter the hostname of your PanelDNS in this server first.']
            : ['success' => true, 'redirectTo' => $url . '/zones'];
    }

    /** The address of the PanelDNS dashboard, '' without a usable hostname. */
    private static function dashboardUrl(array $params): string
    {
        $host = strtolower(trim((string) ($params['serverhostname'] ?? '')));
        $port = (int) ($params['serverport'] ?? 0);
        if (preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/D', $host) !== 1) return '';
        return (!empty($params['serversecure']) ? 'https' : 'http') . '://' . $host
            . ($port > 0 && !in_array($port, [80, 443], true) ? ':' . $port : '');
    }

    /**
     * Triggered by the "Resend Welcome Email" admin custom button.
     * Uses the same send path as the post-CreateAccount welcome email.
     * WELCOME-LINK-01 (v1.10.0): returns why the email was not sent; it used to answer
     * "success" whatever happened.
     */
    public function resendWelcome(): string
    {
        $id = $this->subClientId();
        if (!$id) return 'Service not provisioned — cannot send welcome email.';

        // SECOND-SERVICE-01: when PanelDNS does not say, leave the portal's address out.
        $sc     = $this->api->get("/api/v1/sub-clients/{$id}");
        $second = !$sc['ok'] || !empty($sc['data']['same_client_as_sub_client_id']);
        return $this->sendWelcomeEmail($second) ?? 'success';
    }

    /**
     * ListAccounts — return all sub-clients on this server for WHMCS sync.
     *
     * PAGING-01 (v1.9.3): PanelDNS returns a FIXED 50 per page and ignores per_page.
     * This used to ask for 100 and stop on the first page shorter than 100 — i.e.
     * always after page 1, so the Sync tool only ever saw 50 sub-clients. It now
     * follows meta.total, up to LIST_ACCOUNTS_MAX_PAGES (5,000 sub-clients). A failed
     * page is an error rather than a partial list: a partial list makes the Sync tool
     * report live services as missing.
     *
     * SYNC-ID-01 (v1.10.0): the fields of
     * https://developers.whmcs.com/provisioning-modules/server-sync/. `username` is the
     * sub-client id, the value WHMCS matches on; `product` is the zone limit, compared
     * with configoption1 (ListAccountsProductField). A sub-client has no domain of its own.
     */
    public static function listAccounts(array $params): array
    {
        try {
            $svc  = new self($params);
            $resp = $svc->api->getAllPages('/api/v1/sub-clients', [], self::LIST_ACCOUNTS_MAX_PAGES);
            if (!$resp['ok']) {
                return ['success' => false, 'error' => 'Could not list PanelDNS sub-clients: ' . ($resp['error'] ?? 'API request failed')];
            }
            if ($resp['truncated'] && function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'ListAccounts:truncated', [], 'Returned the first ' . count($resp['data'])
                    . ' of ' . (int) $resp['total'] . ' sub-clients (page cap).', '');
            }

            $accounts = [];
            foreach ($resp['data'] as $sc) {
                $id = (string) ($sc['id'] ?? '');
                if ($id === '') continue;
                $accounts[] = [
                    'email'            => (string) ($sc['email'] ?? ''),
                    'username'         => $id,
                    'domain'           => '',
                    'uniqueIdentifier' => $id,
                    'product'          => (string) ($sc['zone_limit'] ?? ''),
                    'primaryip'        => '',
                    'created'          => self::mysqlDate($sc['created_at'] ?? null),
                    'status'           => self::syncStatus((string) ($sc['status'] ?? '')),
                ];
            }

            return ['success' => true, 'accounts' => $accounts];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'ListAccounts failed: ' . get_class($e)];
        }
    }

    /**
     * RECORD-LIMIT-01 / ZONE-LIMIT-01 (v1.10.0): this customer's limits as PanelDNS has them
     * (0 = none of their own), cached for a minute. `records` is per zone.
     *
     * @return array{zones:int, records:int}
     */
    public static function subClientLimits(PanelDnsResellerApi $api, int $subClientId): array
    {
        $key    = 'paneldns-sub-limits:' . $subClientId;
        $cached = self::cacheGet($key);
        if (is_array($cached)) return $cached;

        $resp   = $api->subClientSummary($subClientId);
        $raw    = $resp['ok'] && is_array($resp['data']['limits'] ?? null) ? $resp['data']['limits'] : [];
        $limits = ['zones' => max(0, (int) ($raw['zones'] ?? 0)), 'records' => max(0, (int) ($raw['records'] ?? 0))];
        if ($resp['ok']) self::cachePut($key, $limits, self::TTL_SUMMARY);
        return $limits;
    }

    /** The overview's counts are out of date after a domain is added or removed. */
    public static function forgetSubClientSummary(int $subClientId): void
    {
        self::cachePut('paneldns-client-sub-summary:' . $subClientId, null, 1);
    }

    /** SYNC-ID-01: an API date as Y-m-d H:i:s, '' when there is none. */
    private static function mysqlDate($iso): string
    {
        $t = is_string($iso) && $iso !== '' ? strtotime($iso) : false;
        return $t === false ? '' : date('Y-m-d H:i:s', $t);
    }

    /** SYNC-ID-01: WHMCS's service status constants (their values are the status names). */
    private static function syncStatus(string $status): string
    {
        $name = $status === 'active' ? 'ACTIVE' : 'SUSPENDED';
        $c    = '\\WHMCS\\Service\\Status::' . $name;
        return defined($c) ? (string) constant($c) : ucfirst(strtolower($name));
    }

    /** BULK-BUTTON-01: the WHMCS admin permission Bulk Sync needs. */
    const BULK_PERMISSION = 'Perform Server Operations';

    /**
     * BULK-BUTTON-01 (v1.10.0): the "Bulk Sync" button on a service page. WHMCS runs module
     * buttons for an admin who may use them and checks its own form token; because this one
     * creates accounts for other services too, it also needs the "Perform Server
     * Operations" permission.
     */
    public static function bulkSyncButton(array $params): string
    {
        if (!self::adminMayBulkSync()) {
            return 'Bulk Sync needs the admin permission "' . self::BULK_PERMISSION . '" (Setup, Administrator Roles). Nothing was changed.';
        }
        $summary = self::bulkSyncForServer($params);
        if (function_exists('logActivity')) {
            logActivity('PanelDNS: Bulk Sync on server #' . (int) ($params['serverid'] ?? 0) . ': ' . mb_substr($summary, 0, 1500));
        }
        return $summary;
    }

    /**
     * The signed-in admin's permissions, from GetAdminDetails
     * (https://developers.whmcs.com/api-reference/getadmindetails/: `adminid`,
     * `allowedpermissions` as a comma-separated string). Fails closed: no admin session,
     * another admin's answer or an unreadable one all refuse.
     */
    private static function adminMayBulkSync(): bool
    {
        $adminId = (int) ($_SESSION['adminid'] ?? 0);
        if ($adminId <= 0 || !function_exists('localAPI')) return false;
        try {
            $r = localAPI('GetAdminDetails', []);
        } catch (\Throwable $e) {
            return false;
        }
        if (!is_array($r) || ($r['result'] ?? '') !== 'success' || (int) ($r['adminid'] ?? 0) !== $adminId) {
            return false;
        }
        return in_array(strtolower(self::BULK_PERMISSION), self::permissionNames($r['allowedpermissions'] ?? null), true);
    }

    /**
     * BULK-LIMITS-01: the Configurable Options a service was ordered with, name => value.
     * https://developers.whmcs.com/api-reference/getclientsproducts/
     *
     * @throws \RuntimeException when WHMCS does not answer: a guess would set a wrong limit
     */
    private static function orderOptions(int $serviceId): array
    {
        $r = localAPI('GetClientsProducts', ['serviceid' => $serviceId]);
        if (!is_array($r) || ($r['result'] ?? '') !== 'success') {
            throw new \RuntimeException('GetClientsProducts failed');
        }
        $out = [];
        foreach ((array) ($r['products']['product'] ?? []) as $p) {
            if (!is_array($p) || (int) ($p['id'] ?? 0) !== $serviceId) continue;
            foreach ((array) ($p['configoptions']['configoption'] ?? []) as $o) {
                if (is_array($o)) $out[(string) ($o['option'] ?? '')] = $o['value'] ?? '';
            }
        }
        return $out;
    }

    /**
     * BULK-01: Bulk-sync all WHMCS services on this server to PanelDNS sub-clients.
     *
     * Called from the "Bulk Sync" button on a service page (BULK-BUTTON-01). Iterates
     * every Active/Suspended tblhosting row on this WHMCS server and ensures a
     * matching PanelDNS sub-client exists:
     *
     *   1. Already has dedicatedip set → skip (already provisioned; no API call).
     *   2. No dedicatedip → look the client's email up in PanelDNS (exact match, all
     *      result pages). If found → report it for review and leave the service alone.
     *      If not found → create a sub-client and store the id PanelDNS returns.
     *
     * NO-EMAIL-LINK-01 (v1.9.4): an email match is NEVER linked. Up to 1.9.3 a match
     * that no other live service used was written into dedicatedip, so one click
     * linked every unlinked service to whatever sub-client shared its client's email.
     * WHMCS does not verify client emails: a client who set their email to someone
     * else's became that person in PanelDNS (portal login, Terminate). A match is now
     * listed under "Needs review" with the service and
     * sub-client ids; linking is a per-service admin step (enter the id in Dedicated IP
     * and run Create), after the admin has confirmed who owns the sub-client.
     *
     * Welcome emails are NOT sent during bulk sync — clients are provisioned
     * silently. The reseller can trigger one per service with Resend Welcome Email.
     *
     * Capped at 200 unlinked services per run to prevent PHP timeouts on large installs.
     * Re-run to continue if the cap is hit. Stops early on a PanelDNS rate limit.
     *
     * @param array $params  WHMCS server params (serverhostname, serveraccesshash, …)
     * @return string  Summary line: "Created: N | Needs review (not linked): N | Skipped: N
     *                 [| Review: …] [| Errors: …]"
     */
    public static function bulkSyncForServer(array $params): string
    {
        try {
            // SEC-H7: SSRF pre-flight runs inside buildApi().
            $api = self::buildApi($params);
        } catch (\Throwable $e) {
            return $e->getMessage() === self::KEY_UNREADABLE
                ? self::MSG_KEY_UNREADABLE
                : 'Server hostname resolves to a private/reserved IP address.';
        }

        // Verify connectivity before touching the DB.
        $ping = $api->ping();
        if (!$ping['ok']) {
            return 'Connection failed: ' . ($ping['error'] ?? 'unknown error');
        }

        $serverId = (int) ($params['serverid'] ?? 0);
        if ($serverId <= 0) {
            return 'No server ID in params.';
        }
        $hostname = (string) ($params['serverhostname'] ?? '');

        // BULK-02: fetch Active/Suspended services with client + product config in one join.
        try {
            $services = \WHMCS\Database\Capsule::table('tblhosting as h')
                ->join('tblclients as c', 'c.id', '=', 'h.userid')
                ->join('tblproducts as p', 'p.id', '=', 'h.packageid')
                ->where('h.server', $serverId)
                ->whereIn('p.servertype', PanelDnsResellerHooks::SERVERTYPES)
                ->whereIn('h.domainstatus', ['Active', 'Suspended'])
                ->select([
                    'h.id as serviceid',
                    'h.userid',
                    'h.dedicatedip',
                    'h.domainstatus',
                    'c.email',
                    'c.firstname',
                    'c.lastname',
                    'p.configoption1 as zone_limit',
                    'p.configoption2 as max_records',
                ])
                ->get()
                ->all();
        } catch (\Throwable $e) {
            // FIX-C2: redact exception message — may contain SQL fragments.
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'error:bulkSync:db', [], get_class($e) . ': ' . $e->getMessage(), '');
            }
            return 'DB error — see module log for details.';
        }

        if (empty($services)) {
            return 'No active or suspended services found on this server.';
        }

        $cap      = 200; // BULK-03: hard cap — re-run to process remainder
        $created  = 0;
        $skipped  = 0;
        $review   = []; // NO-EMAIL-LINK-01: email matches, reported and never linked
        $errors   = [];
        $processed = 0;

        foreach ($services as $svc) {
            // Already provisioned — nothing to do. BULK-CAP-01 (v1.10.0): not counted
            // towards the cap; with 200 linked services first, a re-run used to reach the
            // cap without ever getting to an unlinked one.
            if (!empty($svc->dedicatedip) && is_numeric(trim((string) $svc->dedicatedip))) {
                $skipped++;
                continue;
            }

            if ($processed >= $cap) {
                $errors[] = "Cap reached ({$cap} services). Re-run to continue.";
                break;
            }
            $processed++;

            $email = trim((string) ($svc->email ?? ''));
            if ($email === '') {
                $errors[] = "Service #{$svc->serviceid}: client has no email address.";
                continue;
            }

            // Search for an existing sub-client with this exact email (all pages).
            $search = $api->findSubClientByEmail($email);
            if (!$search['ok']) {
                if ((int) $search['status'] === 429) {
                    $errors[] = 'Stopped: ' . $search['error'] . ' Re-run to continue.';
                    break;
                }
                $errors[] = "Service #{$svc->serviceid}: lookup failed — " . $search['error'];
                continue;
            }
            $existing = $search['sub_client'];

            if ($existing !== null) {
                // BULK-04 / NO-EMAIL-LINK-01: a sub-client already has this email. Report
                // it; never store its id on the service — the email proves nothing.
                $existingId = (int) ($existing['id'] ?? 0);
                $review[] = self::bulkReviewLine((int) $svc->serviceid, $existingId, $hostname);
                continue;
            }

            // BULK-05: provision — no sub-client exists; create one.
            $name = trim(($svc->firstname ?? '') . ' ' . ($svc->lastname ?? ''));
            if ($name === '') $name = $email;

            // BULK-LIMITS-01: the limits Create would set, order options and add-ons included.
            try {
                $limits = self::limitsFor(
                    $svc->zone_limit ?? 5,
                    $svc->max_records ?? 100,
                    self::orderOptions((int) $svc->serviceid),
                    (int) $svc->serviceid
                );
            } catch (\Throwable $e) {
                $errors[] = "Service #{$svc->serviceid}: its order options could not be read; not created.";
                continue;
            }

            // No password (NO-PASSWORD-01): the customer signs in through WHMCS.
            // Welcome email intentionally skipped for bulk operations.
            $resp = $api->createSubClient([
                'name'        => mb_substr($name, 0, 128),
                'email'       => $email,
                'status'      => $svc->domainstatus === 'Active' ? 'active' : 'suspended',
            ] + $limits);

            if (!$resp['ok']) {
                if ((int) $resp['status'] === 429) {
                    $errors[] = 'Stopped: ' . $resp['error'] . ' Re-run to continue.';
                    break;
                }
                $errors[] = "Service #{$svc->serviceid} ({$email}): " . ($resp['error'] ?? 'create failed');
                continue;
            }

            $newId = (int) ($resp['data']['id'] ?? 0);
            if ($newId <= 0) {
                $errors[] = "Service #{$svc->serviceid}: created but no id returned.";
                continue;
            }

            try {
                \WHMCS\Database\Capsule::table('tblhosting')
                    ->where('id', $svc->serviceid)
                    ->update(['dedicatedip' => (string) $newId, 'username' => (string) $newId]); // SYNC-ID-01
            } catch (\Throwable $e) {
                $errors[] = "Service #{$svc->serviceid}: ID store failed after create.";
            }

            $created++;
        }

        $summary = "Created: {$created} | Needs review (not linked): " . count($review)
            . " | Skipped (already provisioned): {$skipped}";
        if (!empty($review)) {
            $summary .= ' | Review: ' . implode('; ', array_slice($review, 0, 5));
            if (count($review) > 5) {
                $summary .= ' … (' . count($review) . ' total)';
            }
            $summary .= ". These were NOT linked — a matching email does not prove ownership. To link one after"
                . " confirming the client owns that sub-client, enter its id in the service's Dedicated IP field and run Create."
                . " For a second service of the same client, run Create on it";
        }
        if (!empty($errors)) {
            $first5 = array_slice($errors, 0, 5);
            $summary .= ' | Errors: ' . implode('; ', $first5);
            if (count($errors) > 5) {
                $summary .= ' … (' . count($errors) . ' total)';
            }
        }
        return $summary;
    }

    /**
     * NO-EMAIL-LINK-01: one Bulk Sync "Needs review" entry. Informational only — it notes
     * whether another live service already uses the sub-client, and links nothing.
     */
    private static function bulkReviewLine(int $serviceId, int $subClientId, string $hostname): string
    {
        if ($subClientId <= 0) {
            return "service #{$serviceId}: a sub-client has this client's email but PanelDNS returned no id for it";
        }
        $usedBy = '';
        try {
            $live = array_filter(
                self::linkedServices($subClientId, $serviceId, $hostname),
                fn ($o) => !in_array((string) $o->domainstatus, ['Terminated', 'Cancelled', 'Fraud'], true)
            );
            if ($live !== []) {
                $usedBy = ', already used by service #' . (int) reset($live)->id;
            }
        } catch (\Throwable $e) { /* informational only */ }
        return "service #{$serviceId}: sub-client #{$subClientId} has this client's email{$usedBy}";
    }

    /**
     * P2.3: render the admin service-detail panel for the reseller module.
     * Pulls /api/v1/sub-clients/{id}/summary and the first page of zones, cached
     * together for 60 s (RATE-CALLS-01: the zone list was fetched on every render).
     */
    public static function adminServicesTabFields(array $params): array
    {
        try {
            $svc = new self($params);
        } catch (\Throwable $e) {
            return ['PanelDNS' => '<em>Server configuration error (see module log).</em>'];
        }
        $id  = $svc->subClientId();
        if (!$id) {
            return ['PanelDNS' => self::STAFF_RUN_CREATE];
        }

        $cacheKey = 'paneldns-sub-summary:' . $id;
        $cached = self::cacheGet($cacheKey);

        if (!is_array($cached) || !isset($cached['summary'])) {
            $resp = $svc->api->subClientSummary($id);
            if (!$resp['ok']) {
                return [
                    'PanelDNS Sub-client ID' => htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8'),
                    'PanelDNS Status'        => '<strong style="color:#b3261e;">' . htmlspecialchars(self::staffError($resp, $id), ENT_QUOTES, 'UTF-8') . '</strong>',
                ];
            }

            // ZONE-LIST-01: the first page (PanelDNS returns 50; per_page is ignored)
            // gives the first names plus meta.total for the "and N more" line.
            $names = [];
            $total = 0;
            $zonesResp = $svc->api->get('/api/v1/zones', ['sub_client_id' => $id]);
            if ($zonesResp['ok'] && is_array($zonesResp['data'])) {
                foreach (array_slice($zonesResp['data'], 0, 20) as $z) {
                    $names[] = (string) ($z['name'] ?? '');
                }
                $total = (int) ($zonesResp['meta']['total'] ?? count($zonesResp['data']));
            }

            $cached = ['summary' => $resp['data'], 'zone_names' => $names, 'zones_total' => $total];
            self::cachePut($cacheKey, $cached, self::TTL_SUMMARY);
        }

        $summary  = (array) $cached['summary'];
        $sub      = $summary['sub_client'] ?? [];
        $usage    = $summary['usage']      ?? [];
        $limits   = $summary['limits']     ?? [];
        $status   = $sub['status'] ?? 'unknown';
        $second   = PanelDnsResellerHooks::parseId($sub['same_client_as_sub_client_id'] ?? null);
        // ADMIN-TAB-01 (v1.10.0): at least 4.5:1 on white and on WHMCS's light grey rows.
        $colour   = $status === 'active' ? '#0b6b4f' : ($status === 'suspended' ? '#8a4b00' : '#555');

        $moduleVersion = defined('PANELDNS_RESELLER_MODULE_VERSION')
            ? PANELDNS_RESELLER_MODULE_VERSION : 'unknown';

        // Feature 5 — live per-sub-client usage fields.
        // Zone and record bars show a colour-coded utilisation indicator so
        // the operator can spot near-limit accounts at a glance.
        $zonesUsed  = (int) ($usage['zones']   ?? 0);
        $zonesLimit = (int) ($limits['zones']  ?? 0);
        $recsUsed   = (int) ($usage['records'] ?? 0);
        $recsLimit  = (int) ($limits['records'] ?? 0);

        $zonePct = $zonesLimit > 0 ? (int) min(100, round($zonesUsed * 100 / $zonesLimit)) : 0;

        $bar = function (int $pct): string {
            return sprintf(
                ' <span style="display:inline-block;width:80px;height:8px;background:#e5e7eb;border-radius:4px;vertical-align:middle;overflow:hidden;">'
                . '<span style="display:block;height:100%%;width:%d%%;background:%s;border-radius:4px;"></span></span>'
                . ' <span style="color:#555;">%d%%</span>',
                $pct,
                $pct >= 90 ? '#dc2626' : ($pct >= 75 ? '#f59e0b' : '#0891b2'),
                $pct
            );
        };
        $zoneBar = $zonesLimit > 0 ? $bar($zonePct) : '';


        // The sub-client resource carries updated_at, not a sync time.
        $updated = PanelDnsResellerText::date(is_string($sub['updated_at'] ?? null) ? $sub['updated_at'] : null, false);
        $updatedDisplay = $updated !== '' ? htmlspecialchars($updated, ENT_QUOTES, 'UTF-8') : 'Not known';

        $zoneNames = 'None yet';
        $names = array_map(fn ($n) => htmlspecialchars($n, ENT_QUOTES, 'UTF-8'), (array) ($cached['zone_names'] ?? []));
        if ($names !== []) {
            $zoneNames = implode('<br>', $names);
            $more = (int) ($cached['zones_total'] ?? 0) - count($names);
            if ($more > 0) {
                $zoneNames .= '<br><em style="color:#555;">… and ' . $more . ' more</em>';
            }
        }

        return [
            'Module version'         => 'paneldnsreseller v' . htmlspecialchars($moduleVersion, ENT_QUOTES, 'UTF-8'),
            'PanelDNS Sub-client ID' => '<strong>' . htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8') . '</strong>',
            'Status'                 => sprintf(
                '<span style="color:%s; font-weight:600; text-transform:capitalize;">%s</span>',
                $colour,
                htmlspecialchars($status, ENT_QUOTES, 'UTF-8')
            ),
            'Sub-client Email'       => htmlspecialchars((string) ($sub['email'] ?? ''), ENT_QUOTES, 'UTF-8'),
            // SECOND-SERVICE-01
            'Second service'         => $second !== null
                ? "Same customer as sub-client #{$second}. It has no password: it opens only from WHMCS." : 'No',
            'Domains used / limit'   => sprintf('%d / %s', $zonesUsed, $zonesLimit > 0 ? $zonesLimit : '∞') . $zoneBar,
            // RECORD-LIMIT-01 (v1.10.0): usage.records is the total over all zones and
            // limits.records is per zone, so they are not compared. Up to 1.9.9 five zones
            // of 40 records showed "200 / 100" and a full red bar.
            'Records'                => $recsUsed . ' in total, '
                . ($recsLimit > 0 ? 'up to ' . $recsLimit . ' per domain' : 'no limit per domain'),
            'Last updated'           => $updatedDisplay,
            'Domains'                => $zoneNames,
            // STAFF-VIEW-01: a link, until it is clicked.
            'DNS records'            => PanelDnsResellerStaffView::html($svc->api, $params, $id, $_GET, self::dashboardUrl($params)),
            'Server'                 => htmlspecialchars(
                ($svc->params['serverhostname'] ?? ''),
                ENT_QUOTES,
                'UTF-8'
            ),
        ];
    }

    /** ADMIN-TAB-01 (v1.10.0): a failed lookup for staff, with what to do about it. */
    private static function staffError(array $resp, int $subClientId): string
    {
        $status = (int) ($resp['status'] ?? 0);
        return match (true) {
            $status === 401, $status === 403 => self::STAFF_SCOPE_HELP,
            $status === 404 => "PanelDNS has no sub-client {$subClientId} for this API token. Check the Dedicated IP field; if it is empty or wrong, run Create.",
            $status === 429 => 'PanelDNS is busy. Open this page again in a minute.',
            $status === 0, $status >= 500 => 'PanelDNS did not answer. Run Check Setup; the module log has the details.',
            default => (string) ($resp['error'] ?? '') !== '' ? (string) $resp['error'] : 'The lookup failed. The module log has the details.',
        };
    }

    /** The embedded DNS manager pages and form targets (customAction values). */
    const EMBEDDED_ACTIONS = [
        'zones', 'records', 'zone-create', 'zone-import',
        'zone-export', // EXPORT-01: BIND download — EmbeddedDnsManager streams and exits
        'do-zone-create', 'do-zone-import', 'do-zone-delete',
        'do-record-create', 'do-record-update', 'do-record-delete',
        // DNSSEC-02 (v1.9.3): the toggle form posted here but the action was missing from
        // this list, so it fell through to the overview and never ran.
        'do-dnssec-toggle',
        // v1.10.0: the pages that ask before deleting, and the link from the domain page.
        'zone-delete', 'record-delete', 'domain',
        // SCAN-01, EMAIL-SETUP-01, NS-CHANGE-01
        'scan', 'do-scan', 'do-scan-add', 'email', 'do-email', 'nameservers', 'do-ns-check', 'do-nameservers',
        // HISTORY-01, REDIRECTS-01, ZONE-LINK-01
        'history', 'do-undo', 'redirects', 'redirect-delete', 'do-redirect-create', 'do-redirect-update', 'do-redirect-delete', 'portal',
    ];

    /**
     * CLIENT-ROUTE-01: the requested page. WHMCS does not put request parameters in
     * $params; the embedded pages are selected with ?customAction= (the WHMCS sample
     * module's pattern). $params['customAction'] is still honoured if a caller sets it.
     *
     * @internal public for unit tests.
     */
    public static function requestedAction(array $params, array $request): string
    {
        $a = $params['customAction'] ?? $request['customAction'] ?? '';
        return is_string($a) ? $a : '';
    }

    /**
     * WHMCS-PERM-01 (v1.9.6): the WHMCS user permission that allows a user to open the
     * DNS portal and to use the embedded DNS manager: "Perform Single Sign-On"
     * (`productsso`), the permission WHMCS itself requires for ServiceSingleSignOn. Both
     * give the same power (the portal can do everything the embedded manager does), so
     * one permission gates both.
     */
    const MANAGE_PERMISSION = 'productsso';

    /**
     * WHMCS-PERM-01 (v1.9.6): may the signed-in WHMCS user manage this service's DNS?
     *
     * WHMCS 8 accounts can have several users with per-user permissions. WHMCS checks
     * `productsso` before its own Login button runs ServiceSingleSignOn, but the module's
     * in-template portal button (?customAction=sso) and the embedded DNS manager ran for
     * anyone who could open the product page, so a user invited with view-only access got
     * a full portal login and could delete zones.
     *
     * Checked with the documented WHMCS APIs: \WHMCS\Authentication\CurrentUser user() and
     * client() (https://developers.whmcs.com/advanced/authentication/), Client::isOwnedBy()
     * (https://developers.whmcs.com/classes/whmcs/user/client/) — the owner holds every
     * permission — and for any other user localAPI GetUserPermissions(user_id, client_id)
     * (https://developers.whmcs.com/api-reference/getuserpermissions/), whose permission
     * names are those of GetPermissionsList. Fails closed: no user, another client
     * account, an API error or an unreadable answer all refuse.
     */
    public static function userMayManage(array $params): bool
    {
        return self::userHolds($params, self::MANAGE_PERMISSION);
    }

    /**
     * NS-CHANGE-01 (v1.10.0): the WHMCS permission for changing a domain. GetPermissionsList
     * (https://developers.whmcs.com/api-reference/getpermissionslist/) has two for domains:
     * `domains` (see them) and `managedomains`.
     */
    const NAMESERVER_PERMISSION = 'managedomains';

    /** NS-CHANGE-01: may the signed-in user change a domain's nameservers? Fails closed. */
    public static function userMayChangeNameservers(array $params): bool
    {
        return self::userHolds($params, self::NAMESERVER_PERMISSION);
    }

    /** The signed-in user owns this client account, or holds $permission on it. */
    private static function userHolds(array $params, string $permission): bool
    {
        $clientId = (int) ($params['userid'] ?? 0);
        if ($clientId <= 0 || !class_exists('\\WHMCS\\Authentication\\CurrentUser')) {
            return false;
        }
        try {
            $current = new \WHMCS\Authentication\CurrentUser();
            $user    = $current->user();
            $client  = $current->client();
            if (!$user || !$client || (int) $client->id !== $clientId) {
                return false;
            }
            if ($client->isOwnedBy($user)) {
                return true;
            }
            $resp = localAPI('GetUserPermissions', ['user_id' => (int) $user->id, 'client_id' => $clientId]);
            if (!is_array($resp) || ($resp['result'] ?? '') !== 'success') {
                return false;
            }
            return in_array($permission, self::permissionNames($resp['permissions'] ?? null), true);
        } catch (\Throwable $e) {
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'error:userMayManage', ['client_id' => $clientId, 'permission' => $permission], get_class($e), '');
            }
            return false;
        }
    }

    /**
     * WHMCS-PERM-01: permission names from a GetUserPermissions answer — a list, a
     * comma-separated string, a nested list or a name => true map.
     *
     * @return string[]
     * @internal public for unit tests.
     */
    public static function permissionNames($raw): array
    {
        if (is_string($raw)) {
            $raw = [$raw];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        array_walk_recursive($raw, function ($v, $k) use (&$out) {
            if (is_string($k) && ($v === true || $v === 1 || $v === '1')) {
                $out[] = strtolower(trim($k));
            } elseif (is_string($v)) {
                foreach (explode(',', $v) as $name) {
                    $out[] = strtolower(trim($name));
                }
            }
        });
        return array_values(array_unique(array_filter($out, fn ($n) => $n !== '')));
    }

    /**
     * THEME-PAGE-01 (v1.10.0): the DNS pages replace the service page's overview tab
     * (`tabOverviewReplacementTemplate` + `templateVariables`), as WHMCS's sample module
     * does for its own pages (https://github.com/WHMCS/sample-provisioning-module). As
     * plain module output they sat centred below the billing details, with a page of other
     * content above them on a phone. The overview stays module output (`templatefile`), so
     * the billing details, Upgrade and Cancel around it stay visible.
     */
    public static function clientArea(array $params): array
    {
        PanelDnsResellerLang::forClient($params, (int) ($params['userid'] ?? 0)); // LANG-01
        $page = self::clientAreaPage($params);
        $vars = (array) ($page['vars'] ?? []) + ['dns_t' => PanelDnsResellerLang::all(), 'serviceid' => (int) ($params['serviceid'] ?? 0)];
        if ($page['templatefile'] === 'templates/client/overview') {
            $vars += array_fill_keys([
                'paneldns_sub_client_id', 'paneldns_can_manage', 'paneldns_manage_reason', 'paneldns_notice',
                'service_suspended', 'paneldns_status', 'paneldns_usage', 'paneldns_limits', 'paneldns_error',
                'paneldns_nameservers', 'paneldns_zones_health',
            ], null);
        }
        $vars['ui_css'] = self::asset('dns.css');
        $vars['ui_js']  = self::asset('dns.js');

        if ($page['templatefile'] === 'templates/client/overview') {
            return ['templatefile' => $page['templatefile'], 'vars' => $vars];
        }
        return [
            'tabOverviewReplacementTemplate' => $page['templatefile'] . '.tpl',
            'templateVariables'              => $vars,
        ];
    }

    /** A file of templates/client/, printed inside the page: a link to it would name the module. */
    private static function asset(string $file): string
    {
        return (string) @file_get_contents(dirname(__DIR__) . '/templates/client/' . $file);
    }

    /** @return array{templatefile:string, vars:array} */
    private static function clientAreaPage(array $params): array
    {
        // T1.4: dispatch on customAction to either the embedded DNS
        // manager (zones / records / create / import / mutations) or
        // the legacy "overview" template with usage cards + SSO button.
        $action = self::requestedAction($params, $_REQUEST);

        try {
            $svc = new self($params);
        } catch (\Throwable $e) {
            if (function_exists('logModuleCall')) {
                logModuleCall(self::MODULE, 'error:clientArea', [], get_class($e), '');
            }
            return [
                'templatefile' => 'templates/client/overview',
                'vars' => ['paneldns_error' => PanelDnsResellerLang::t('load_failed'), 'paneldns_nameservers' => []],
            ];
        }

        // SVC-STATUS-01 (v1.9.6): the portal button and the embedded DNS manager only for an
        // Active service. Up to 1.9.5 nothing here looked at the service status: whether a
        // Suspended, Pending or Terminated (grace period) service could edit DNS depended on
        // WHMCS's page rendering alone, and PanelDNS refuses writes through the reseller
        // token only for a suspended ZONE, not a suspended sub-client. A missing status
        // refuses too. WHMCS passes the service status as $params['status'].
        $serviceStatus = is_string($params['status'] ?? null) ? $params['status'] : '';
        $active        = $serviceStatus === 'Active';

        // WHMCS-PERM-01 (v1.9.6): ... and only for a user with the "Perform Single Sign-On"
        // permission; anyone else gets the read-only overview.
        $mayManage = $active && self::userMayManage($params);
        $reason    = null;
        if (!$active) {
            $reason = match ($serviceStatus) {
                'Suspended' => PanelDnsResellerLang::t('service_suspended'),
                'Pending'   => PanelDnsResellerLang::t('not_ready'),
                default     => PanelDnsResellerLang::t('service_inactive'),
            };
        } elseif (!$mayManage) {
            $reason = PanelDnsResellerLang::t('user_may_not');
        }

        $notice = null;
        if (!$mayManage && ($action === 'sso' || in_array($action, self::EMBEDDED_ACTIONS, true))) {
            $notice = $active ? PanelDnsResellerLang::t('no_permission') : $reason;
            $action = '';
        }

        // SSO-CLIENT-01: handle the in-template "Open DNS control panel" button.
        // Mints a 60-second SSO token and redirects via a JS template.
        // ServiceSingleSignOn() handles the same flow from WHMCS's own link button.
        if ($action === 'sso') {
            $id = $svc->subClientId();
            if ($id) {
                $resp = $svc->api->mintSubClientSsoToken($id);
                if ($resp['ok'] && !empty($resp['data']['login_url'])) {
                    return [
                        'templatefile' => 'templates/client/sso-redirect',
                        'vars'         => ['redirect_url' => $resp['data']['login_url']],
                    ];
                }
            }
            return [
                'templatefile' => 'templates/client/overview',
                'vars'         => [
                    'paneldns_error'       => PanelDnsResellerLang::t('login_failed'),
                    'paneldns_nameservers' => [],
                ],
            ];
        }

        if (in_array($action, self::EMBEDDED_ACTIONS, true)) {
            $subClientId = $svc->subClientId();
            if (!$subClientId) {
                return [
                    'templatefile' => 'templates/client/overview',
                    'vars' => ['paneldns_error' => PanelDnsResellerLang::t('not_ready'), 'paneldns_nameservers' => []],
                ];
            }
            $mgr = new PanelDnsEmbeddedDnsManager($svc->api, $subClientId, $params);
            return $mgr->handle($action);
        }

        // Default — render the overview with usage cards.
        $vars = [
            'paneldns_sub_client_id' => $svc->subClientId(), // NO-EMAIL-LINK-03: dedicatedip only
            'paneldns_can_manage'    => $mayManage,          // WHMCS-PERM-01 / SVC-STATUS-01: show the DNS buttons
            'paneldns_manage_reason' => $reason,
            'paneldns_notice'        => $notice,
            'service_suspended'      => $serviceStatus === 'Suspended', // PAY-LINK-01: link to the invoices
            'paneldns_status'        => 'unknown',
            'paneldns_usage'         => null,
            'paneldns_limits'        => null,
            'paneldns_error'         => null,
            'paneldns_nameservers'   => [], // NS-01: populated below once API is available
            'paneldns_zones_health'  => null,
        ];

        $id = $svc->subClientId();
        if (!$id) {
            return ['templatefile' => 'templates/client/overview', 'vars' => $vars];
        }

        // RATE-CALLS-01: summary and zone health are cached together for 60 s and the
        // nameservers for 5 min, so a page view is usually 0–1 API calls (was 3–4).
        $cacheKey = 'paneldns-client-sub-summary:' . $id;
        $data = self::cacheGet($cacheKey);

        if (!is_array($data) || !array_key_exists('zones_health', $data)) {
            $resp = $svc->api->subClientSummary($id);
            if (!$resp['ok']) {
                if (function_exists('logModuleCall')) {
                    logModuleCall(self::MODULE, 'clientArea:summary', ['sub_client_id' => $id], (string) $resp['error'], '');
                }
                // Clients see a generic line; the detail is in the module log.
                $vars['paneldns_error'] = (int) $resp['status'] === 429
                    ? PanelDnsResellerLang::t('busy')
                    : PanelDnsResellerLang::t('load_failed');
                $vars['paneldns_nameservers'] = $svc->resolveNameservers();
                return ['templatefile' => 'templates/client/overview', 'vars' => $vars];
            }
            $data = (array) $resp['data'];

            // Feature 6 — zone health widget: the client's zones that are NOT active, so
            // problems show first. PAGING-01: follows the pages (50 each), up to 200 zones.
            $troubled = [];
            $zonesResp = $svc->api->getAllPages('/api/v1/zones', ['sub_client_id' => $id], 4);
            foreach ($zonesResp['data'] as $z) {
                $zStatus = (string) ($z['status'] ?? 'active');
                if ($zStatus !== 'active') {
                    $troubled[] = ['name' => (string) ($z['name'] ?? ''), 'status' => $zStatus];
                }
            }
            $data['zones_health'] = $troubled ?: null;

            self::cachePut($cacheKey, $data, self::TTL_SUMMARY);
        }

        $vars['paneldns_status']       = $data['sub_client']['status'] ?? 'unknown';
        $vars['paneldns_usage']        = $data['usage'] ?? null;
        $vars['paneldns_limits']       = $data['limits'] ?? null;
        // LANG-01: the texts are added after the cache, which users of any language share.
        $vars['paneldns_zones_health'] = is_array($data['zones_health'] ?? null)
            ? array_map(static fn (array $z): array => $z + PanelDnsResellerText::zoneStatus((string) $z['status']), $data['zones_health'])
            : null;
        // NS-01: always show nameservers so clients know where to point their domains.
        $vars['paneldns_nameservers']  = $svc->resolveNameservers();

        // CONSENT-R-04 (v1.9.3): the re-consent banner was removed. It read
        // sub_client.requires_consent and sub_client.portal_sso_url, neither of which
        // PanelDNS's sub-client resource returns, so it could never show.

        return ['templatefile' => 'templates/client/overview', 'vars' => $vars];
    }

    /** Merge fields shared by the welcome and resend paths. */
    private function welcomeContext(): array
    {
        // For the reseller-tier portal URL we use /api/v1/summary's links.portal.
        $context = [];
        $org = $this->orgSummary();
        if ($org !== null) {
            $context['portal_url'] = (string) ($org['links']['portal'] ?? '');
            $context['org_slug']   = (string) ($org['org']['slug'] ?? '');
        }

        // T2.3 / NS-01: per-product overrides (configoption4-7), else the org's NS.
        $ns = $this->resolveNameservers();
        if (!empty($ns)) {
            $context['nameservers'] = $ns;
        }

        // SOA email override (configoption8) — passed through as merge field
        // for templates that surface it.
        $soaEmail = trim((string) ($this->params['configoption8'] ?? ''));
        if ($soaEmail !== '') {
            $context['soa_email'] = $soaEmail;
        }
        return $context;
    }

    /** @return string|null why it was not sent, for staff; null when it was */
    private function sendWelcomeEmail(bool $second): ?string
    {
        try {
            // SECOND-SERVICE-01: nobody can sign in to a second service at the portal itself.
            $context = ($second ? ['portal_url' => ''] : []) + $this->welcomeContext();
            return PanelDnsResellerWelcomeMail::send((int) ($this->params['serviceid'] ?? 0), $context);
        } catch (\Throwable $e) {
            return 'The welcome email was not sent (' . get_class($e) . ').';
        }
    }
}
