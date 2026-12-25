<?php

/**
 * EmbeddedDnsManager — T1.4 in-WHMCS DNS management for paneldnsreseller.
 *
 * Renders the in-page zone list, record manager, zone create form, and
 * BIND import form. All operations are scoped to the WHMCS customer's
 * `sub_client_id` (stored in the service's `dedicatedip` field) — so a
 * customer can never see or touch another sub-client's zones even if
 * they manipulate URL parameters.
 *
 * AJAX is intentionally NOT used — every mutation is a full-page POST + redirect,
 * like classic WHMCS module flows, and every page works without JavaScript.
 *
 * Pages are selected by the `customAction` request parameter (CLIENT-ROUTE-01);
 * every link and form in templates/client/*.tpl carries it.
 *
 * @package paneldns-whmcs
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

require_once __DIR__ . '/PanelDnsResellerHooks.php'; // ZONE-OWN-01: domain ownership + isYes()
require_once __DIR__ . '/PanelDnsResellerLang.php';  // LANG-01: the texts
require_once __DIR__ . '/PanelDnsResellerText.php';  // CLIENT-TEXT-01: what customers read
require_once __DIR__ . '/PanelDnsResellerRecord.php'; // RECORD-FORM-01
require_once __DIR__ . '/PanelDnsResellerLookup.php'; // SCAN-01
require_once __DIR__ . '/PanelDnsResellerEmailSetup.php'; // EMAIL-SETUP-01
require_once __DIR__ . '/PanelDnsResellerSetupPages.php';
require_once __DIR__ . '/PanelDnsResellerZonePages.php';

class PanelDnsEmbeddedDnsManager
{
    use PanelDnsResellerSetupPages; // copy records, email setup, nameservers
    use PanelDnsResellerZonePages;  // change history, web redirects, control panel link

    /**
     * IMPORT-01 / IMPORT-CHARS-01: PanelDNS validates zone_file as max:51200, and Laravel's
     * `max` on a string counts characters (mb_strlen). Up to 1.9.7 this was counted in
     * bytes, so a zone file with non-ASCII text (a TXT record in another language, a
     * comment) was refused here well below what PanelDNS accepts. No byte ceiling is needed
     * for transport: JSON-encoded, 51,200 characters are at most about 600 KB (unicode
     * escapes, 12 bytes for a character outside the BMP), far under PanelDNS's 10 MB request
     * limit (nginx client_max_body_size, php post_max_size) and WHMCS's own POST limits.
     */
    const IMPORT_MAX_CHARS = 51200;

    /** PAGING-01: zones page at a fixed 50 → 20 pages = 1,000 zones per sub-client. */
    const ZONES_MAX_PAGES = 20;

    /** Records honour per_page (1–500): 20 pages of 500 = 10,000 records. */
    const RECORDS_PER_PAGE  = 500;
    const RECORDS_MAX_PAGES = 20;

    /** SEARCH-01: rows on one page of the domain list (PanelDNS's own page) and of the records. */
    const ZONES_SHOWN   = 50;
    const RECORDS_SHOWN = 100;

    /** SEARCH-01: with fewer rows than this there is no search form: you can see them all. */
    const SEARCH_FROM = 10;

    /** RATE-CALLS-01: DNSSEC status is a round trip to the DNS provider — cache it. */
    const TTL_DNSSEC = 300;

    /** @var PanelDnsResellerApi */ private $api;
    /** @var int */         private $subClientId;
    /** @var array */       private $params;
    /** @var array<int,?array> per-request zone ownership lookups */ private $zoneCache = [];
    /** @var ?array per-request zone list */ private $zonesCache = null;

    public function __construct(PanelDnsResellerApi $api, int $subClientId, array $params)
    {
        $this->api = $api;
        $this->subClientId = $subClientId;
        $this->params = $params;
    }

    /** LANG-01: a text in the customer's language. */
    private static function t(string $key, array $with = []): string
    {
        return PanelDnsResellerLang::t($key, $with);
    }

    // ── Dispatch ─────────────────────────────────────────────────────────────

    /**
     * Returns ['templatefile'=>..., 'vars'=>...] for WHMCS to render.
     */
    public function handle(string $action): array
    {
        // FIX-M6: rate-limit all requests (read + write) to 60 per minute per service.
        if (class_exists('\WHMCS\Cache\Store')) {
            try {
                $rlStore = new \WHMCS\Cache\Store();
                $rlKey   = 'paneldns_rl_' . $this->subClientId;
                $hits    = (int) $rlStore->get($rlKey);
                if ($hits >= 60) {
                    // These are page requests: answer with a page, not a bare JSON body.
                    return [
                        'templatefile' => 'templates/client/overview',
                        'vars' => [
                            'paneldns_error'       => self::t('busy'),
                            'paneldns_nameservers' => [],
                        ],
                    ];
                }
                $rlStore->put($rlKey, $hits + 1, 60);
            } catch (\Throwable $e) {
                if (function_exists('logModuleCall')) {
                    logModuleCall('paneldnsreseller', 'rl_cache_fail', [], get_class($e), '');
                }
            }
        }

        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

        // Verify CSRF on mutating requests.
        if ($isPost && !$this->csrfValid()) {
            return $this->expiredForm($action);
        }

        // Mutations only on POST — a GET to a do-* URL just shows the zone list.
        if (str_starts_with($action, 'do-') && !$isPost) {
            return $this->renderZonesList();
        }

        return match ($action) {
            'zones'        => $this->renderZonesList(),
            'records'      => $this->renderRecords(),
            'zone-create'  => $this->renderZoneCreate(),
            'zone-import'  => $this->renderZoneImport(),
            'zone-delete'  => $this->renderZoneDelete(),
            'record-delete' => $this->renderRecordDelete(),
            'domain'       => $this->renderDomain(),
            // EXPORT-01: BIND text download — outputs file directly and exits.
            'zone-export'  => $this->doZoneExport(),
            // DNSSEC-01: toggle DNSSEC signing at the DNS provider.
            'do-dnssec-toggle' => $this->doDnssecToggle(),
            // Mutations — these handle the POST then redirect to a list page.
            'do-zone-create'  => $this->doZoneCreate(),
            'do-zone-import'  => $this->doZoneImport(),
            'do-zone-delete'  => $this->doZoneDelete(),
            'do-record-create'=> $this->doRecordCreate(),
            'do-record-update'=> $this->doRecordUpdate(),
            'do-record-delete'=> $this->doRecordDelete(),
            // SCAN-01, EMAIL-SETUP-01, NS-CHANGE-01 — see PanelDnsResellerSetupPages.
            'scan'            => $this->renderScan(),
            'do-scan'         => $this->doScan(),
            'do-scan-add'     => $this->doScanAdd(),
            'email'           => $this->renderEmail(),
            'do-email'        => $this->doEmail(),
            'nameservers'     => $this->renderNameservers(),
            'do-ns-check'     => $this->doNameserverCheck(),
            'do-nameservers'  => $this->doNameservers(),
            // HISTORY-01, REDIRECTS-01, ZONE-LINK-01 — see PanelDnsResellerZonePages.
            'history'            => $this->renderHistory(),
            'do-undo'            => $this->doUndo(),
            'redirects'          => $this->renderRedirects(),
            'redirect-delete'    => $this->renderRedirectDelete(),
            'do-redirect-create' => $this->doRedirectSave(0),
            'do-redirect-update' => $this->doRedirectSave((int) ($_POST['redirect_id'] ?? 0)),
            'do-redirect-delete' => $this->doRedirectDelete(),
            'portal'             => $this->openPortal(),
            default        => $this->renderZonesList(),
        };
    }

    // ── Page renders ─────────────────────────────────────────────────────────

    /** The variables every page needs, around its own. */
    private function page(string $template, array $vars): array
    {
        if (in_array($template, ['zone-records', 'nameservers', 'email-setup', 'zone-redirects', 'zone-history', 'zone-scan'], true)) {
            $vars += ['zone_head' => $this->zoneHead((array) $vars['zone'], $vars)];
            // The part of each name before the domain, so the page can show the domain dimmed.
            $tail = '.' . ($vars['zone']['name'] ?? '');
            foreach (['rows', 'changes', 'redirects'] as $list) {
                foreach (is_array($vars[$list] ?? null) ? $vars[$list] : [] as $i => $row) {
                    $host = (string) ($row['host'] ?? '');
                    $vars[$list][$i]['sub'] = strlen($tail) > 1 && str_ends_with($host, $tail) ? substr($host, 0, -strlen($tail)) : '';
                }
            }
        }
        return [
            'templatefile' => 'templates/client/' . $template,
            'vars'         => $vars + [
                'dns_t'      => PanelDnsResellerLang::all(),
                'service_id' => (int) $this->params['serviceid'],
                'flash'      => $this->popFlash(),
                'csrf'       => $this->csrfToken(),
            ],
        ];
    }

    /**
     * SEARCH-01 (v1.10.0): the search text and page number in the address. A plain GET form,
     * so it works without JavaScript and Back returns to the same list.
     *
     * @return array{q:string, page:int}
     */
    private static function search(): array
    {
        $q = is_string($_GET['dnsq'] ?? null) ? htmlspecialchars_decode($_GET['dnsq'], ENT_QUOTES) : '';
        return [
            'q'    => mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', mb_scrub($q, 'UTF-8'))), 0, 100),
            'page' => max(1, min(1000, (int) ($_GET['dnspage'] ?? 1))),
        ];
    }

    /** ZONE-HEAD-01 (v1.11.0): the band above every page of one domain: its status, and which pages it has. The offers are cached. */
    private function zoneHead(array $zone, array $vars): array
    {
        $live  = PanelDnsResellerHooks::zoneIsLive(['data' => $zone]);
        // A page that opened has its own tab, whatever the check of what is offered says.
        $extra = $vars + (isset($vars['has_history'], $vars['has_redirects']) ? [] : $this->zoneOffers($zone, $live));
        return ($live ? PanelDnsResellerText::zoneStatus((string) ($zone['status'] ?? 'active')) : ['label' => self::t('not_live'), 'tone' => 'warn'])
            + ['live' => $live, 'history' => $extra['has_history'], 'redirects' => $extra['has_redirects']];
    }

    /** SEARCH-01: what the template needs for "Page 2 of 5". */
    private static function pager(int $total, int $perPage, int $page): array
    {
        $pages = max(1, (int) ceil($total / $perPage));
        return ['page' => $page, 'pages' => $pages, 'prev' => $page > 1 ? min($page - 1, $pages) : 0, 'next' => $page < $pages ? $page + 1 : 0];
    }

    private function renderZonesList(): array
    {
        ['q' => $q, 'page' => $page] = self::search();

        // PAGING-01: PanelDNS returns 50 zones per page and ignores per_page. The first page
        // loads all of them, for the limit and the list of domains to add. SEARCH-01: a
        // search or a later page asks PanelDNS for just that page.
        $all   = $q === '' && $page === 1;
        $resp  = $all ? $this->ownZones() : $this->api->get('/api/v1/zones',
            ['sub_client_id' => $this->subClientId, 'page' => $page] + ($q !== '' ? ['search' => strtolower($q)] : []));
        $rows  = array_values(array_filter(is_array($resp['data'] ?? null) ? $resp['data'] : [],
            fn ($z) => is_array($z) && (int) ($z['sub_client_id'] ?? $this->subClientId) === $this->subClientId));
        $total = (int) ($resp['total'] ?? $resp['meta']['total'] ?? count($rows));
        $limit = $resp['ok'] && $q === '' ? $this->limits()['zones'] : 0;

        return $this->page('zones-list', [
            'dns_search'      => $q,
            'show_search'     => $q !== '' || $page > 1 || $total > self::SEARCH_FROM,
            'pager'           => self::pager($total, self::ZONES_SHOWN, $page),
            'zones'           => array_map(
                static fn (array $z): array => $z + [
                    'state'        => PanelDnsResellerText::zoneStatus((string) ($z['status'] ?? 'active')),
                    'live'         => PanelDnsResellerHooks::zoneIsLive(['data' => $z]), // ZONE-SERVER-01
                    'last_checked' => PanelDnsResellerText::date(is_string($z['last_synced_at'] ?? null) ? $z['last_synced_at'] : null),
                ],
                array_slice($rows, 0, self::ZONES_SHOWN)
            ),
            'zones_total'     => $total,
            // ZONE-LIMIT-01 (v1.10.0): "5 of 5 used" and no Add button, rather than an Add
            // form that always fails. 0 = no limit of their own.
            'zones_limit'     => $limit,
            'at_limit'        => $limit > 0 && $total >= $limit,
            'available'       => $resp['ok'] && $all ? array_slice($this->domainsToAdd(), 0, 10) : [],
            'error'           => $resp['ok'] ? null : $this->apiError($resp, self::t('load_failed')),
        ]);
    }

    /**
     * @param int|null   $zoneId the zone to show; null = the ?zone= query parameter.
     *   REDIRECT-01 (v1.9.3): after a record POST the zone id is only in the POST body,
     *   and the old $_GET-only lookup sent the client back to the zone list.
     * @param array|null $form   FORM-KEEP-01: the record form as it was sent, after a failure
     */
    private function renderRecords(?int $zoneId = null, ?array $form = null): array
    {
        $zoneId = $zoneId ?? (int) ($_GET['zone'] ?? 0);
        if ($zoneId <= 0) return $this->renderZonesList();

        $zone    = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());

        // PAGING-01: records honour per_page (max 500); follow meta past the first page.
        $records = $this->api->getAllPages(
            "/api/v1/zones/{$zoneId}/records",
            ['per_page' => self::RECORDS_PER_PAGE],
            self::RECORDS_MAX_PAGES
        );
        $rows = [];
        foreach ($records['data'] as $r) {
            if (is_array($r)) $rows[] = self::recordRow($r, (string) ($zone['name'] ?? ''));
        }

        // EDIT-MODE-01 (v1.10.0): ?edit= opens the form on that record. A locked record, or
        // one that is gone, is explained instead of opening a form that cannot be saved.
        $notice = null;
        $editId = $form === null ? (int) ($_GET['edit'] ?? 0) : 0;
        if ($editId > 0 && $records['ok']) {
            $row = null;
            foreach ($rows as $candidate) {
                if ((int) ($candidate['id'] ?? 0) === $editId) $row = $candidate;
            }
            if ($row === null) {
                $notice = self::t('record_gone');
            } elseif ($row['lock'] !== '') {
                $notice = $row['lock'];
            } else {
                $form = self::recordForm($row, $editId);
            }
        }

        // DNSSEC-01: fetch DNSSEC status for display. Non-fatal — if the zone has
        // no provider or the provider doesn't support DNSSEC, we pass supported=false
        // and the template hides the DNSSEC card silently.
        $dnssec = $this->fetchDnssecStatus($zoneId);

        // SEARCH-01: PanelDNS has no search for records, and all of them are here already.
        ['q' => $q, 'page' => $pageNo] = self::search();
        $kinds = array_values(array_unique(array_map(static fn (array $r) => strtoupper((string) ($r['type'] ?? '')), $rows)));
        sort($kinds);
        $kind  = is_string($_GET['dnstype'] ?? null) ? strtoupper($_GET['dnstype']) : '';
        if (!in_array($kind, $kinds, true)) $kind = '';
        $found = array_values(array_filter($rows, static fn (array $r): bool =>
            ($kind === '' || strtoupper((string) ($r['type'] ?? '')) === $kind)
            && ($q === '' || mb_stripos(implode("\n", [$r['host'], $r['type'] ?? '', $r['content'] ?? '', $r['note']]), $q) !== false)));
        $pager  = self::pager(count($found), self::RECORDS_SHOWN, $pageNo);
        $notes  = array_filter($rows, static fn (array $r) => array_key_exists('comment', $r)) !== [];
        $form ??= self::recordForm([], 0);
        $live   = PanelDnsResellerHooks::zoneIsLive(['data' => $zone]); // ZONE-SERVER-01
        $check  = $live ? $this->cachedCheck($zone) : null; // NS-CHANGE-01

        $page = $this->page('zone-records', [
            'dns_search'     => $q,
            'kind'           => $kind,
            'kinds'          => $kinds,
            'show_search'    => $q !== '' || $kind !== '' || count($rows) > self::SEARCH_FROM,
            'pager'          => $pager,
            'found'          => count($found),
            'show_notes'     => $notes, // RECORD-NOTE-01
            'labels'         => PanelDnsResellerText::valueLabels(),
            'names'          => PanelDnsResellerText::NAME_EXAMPLES,
            'guided'         => self::guidedFields($form),
            'ns_check'       => $check,
            // PHONE-FIRST-01: one line on a phone. "Not here" is said only when a check saw it.
            'ns_short'       => self::t(match ($check['state'] ?? '') { 'elsewhere' => 'not_here_short', 'partly' => 'partly_here_short', default => 'works_once_short' }),
            'zone'           => $zone,
            'zone_live'      => $live,
            'records'        => array_slice($found, ($pageNo - 1) * self::RECORDS_SHOWN, self::RECORDS_SHOWN),
            // RECORD-LIMIT-01: this zone's count against the per-zone limit; 0 = none.
            'records_total'  => (int) ($records['total'] ?? count($rows)),
            'records_limit'  => $this->limits()['records'],
            'error'          => $records['ok'] ? null : $this->apiError($records, self::t('load_failed')),
            'form'           => $form,
            // An ALIAS can be made, not made out of another record.
            'types'          => array_diff_key(PanelDnsResellerText::recordTypes(), $form['record_id'] > 0 ? ['ALIAS' => 1] : []),
            'examples'       => PanelDnsResellerText::RECORD_EXAMPLES,
            // NS-CARD-01 / NS-ZONE-01: the "point your domain here" card shows the
            // zone's own nameservers (its provider's, else the org's), from the zone
            // fetched above; the org-wide list only when the zone has none.
            'nameservers'    => PanelDnsResellerService::zoneNameservers($this->api, $this->params, $zone),
            // DNSSEC-01: current signing state + DS records. null if unsupported/no provider.
            'dnssec'         => $dnssec,
        ] + $this->zoneExtras($zone, $live)); // last: these calls may fail, or not exist
        return $notice === null ? $page : $this->withFlash('warning', $notice, $page);
    }

    /** A record as the template shows it: `lock` is why it cannot be changed, '' when it can. */
    private static function recordRow(array $r, string $zoneName): array
    {
        $name = (string) ($r['name'] ?? '');
        return $r + [
            'lock' => PanelDnsResellerText::recordLock($r),
            'note' => is_string($r['comment'] ?? null) ? $r['comment'] : '',
            'host' => $name === '@' || $name === '' ? $zoneName : $name . '.' . $zoneName,
            'shows_priority' => in_array(strtoupper((string) ($r['type'] ?? '')), PanelDnsResellerText::PRIORITY_TYPES, true)
                && ($r['priority'] ?? null) !== null,
        ];
    }

    /**
     * The record form's values. RECORD-LOCK-01 (v1.10.0): a type the form does not offer
     * (ALIAS, DS, …) is `type_fixed`: shown, not chosen. Up to 1.9.9 such a record opened as
     * type A and saving could change it.
     *
     * RECORD-FORM-01 (v1.10.0): `parts` are the fields of an SRV, CAA, TLSA or SSHFP value,
     * `raw` the same value as one line. $values may bring them (a form that was sent); else
     * they are read from `content`, and `raw` is used when the fields cannot show it.
     *
     * @return array{record_id:int, name:string, type:string, type_fixed:bool, content:string, ttl:string, priority:string, note:string, raw:string, parts:array<string,string>, is_guided:bool}
     */
    private static function recordForm(array $values, int $recordId): array
    {
        $type  = strtoupper(trim((string) ($values['type'] ?? 'A')));
        $fixed = $recordId > 0 && in_array($type, PanelDnsResellerText::KEEP_TYPES, true);
        if (!$fixed && !isset(PanelDnsResellerText::RECORD_TYPES[$type])) $type = 'A';

        $content = (string) ($values['content'] ?? '');
        $raw     = (string) ($values['raw'] ?? '');
        $parts   = $values['parts'] ?? null;
        if ($parts === null && $content !== '' && isset(PanelDnsResellerRecord::GUIDED[$type])) {
            $parts = PanelDnsResellerRecord::split($type, $content);
            if ($parts === null) $raw = $content;
            $content = '';
        }
        return [
            'record_id'      => $recordId,
            'name'           => (string) ($values['name'] ?? ''),
            'type'           => $type,
            'type_fixed'     => $fixed,
            'content'        => $content,
            'ttl'            => (string) ($values['ttl'] ?? PanelDnsResellerRecord::TTL_DEFAULT),
            'priority'       => (string) ($values['priority'] ?? ''),
            'note'           => (string) ($values['note'] ?? $values['comment'] ?? ''),
            'raw'            => $raw,
            'parts'          => $parts ?? [],
            'is_guided'      => !$fixed && isset(PanelDnsResellerRecord::GUIDED[$type]),
        ];
    }

    /**
     * RECORD-FORM-01: the guided fields of every such type, for the template. Only the
     * chosen type's are enabled; the script switches them, and without it the page is
     * loaded again ("Show the fields for this type").
     *
     * @return list<array{type:string, on:bool, fields:list<array>}>
     */
    private static function guidedFields(array $form): array
    {
        $out = [];
        foreach (PanelDnsResellerRecord::GUIDED as $type => $parts) {
            $on     = $type === $form['type'];
            $fields = [];
            foreach ($parts as $key => $part) {
                $value   = (string) (($on ? $form['parts'][$key] ?? null : null) ?? $part['default']);
                $name    = strtolower("{$type}_{$key}"); // also the key of its texts
                $options = [];
                foreach ($part['options'] ?? [] as $v => $label) {
                    $options[] = ['value' => (string) $v, 'label' => $label !== '' ? $label : self::t("{$name}_{$v}"), 'selected' => (string) $v === $value];
                }
                $fields[] = ['name' => $name, 'label' => self::t($name), 'help' => self::t($name . '_help'), 'value' => $value, 'options' => $options];
            }
            $out[] = ['type' => $type, 'on' => $on, 'raw' => $on ? $form['raw'] : '', 'example' => PanelDnsResellerText::RECORD_EXAMPLES[$type], 'fields' => $fields];
        }
        return $out;
    }

    /**
     * INPUT-ENC-01 (v1.10.0): a text field as the customer typed it. Whether WHMCS turns
     * quotes and & in form fields into HTML entities is not documented, and a TXT or CAA
     * value or a zone file with &quot; in it is wrong. The forms therefore send a known
     * value along (`enc`, the characters &"): if that arrives changed, the text is changed
     * back the same way, once.
     */
    private static function typed(string $key): ?string
    {
        if (!is_string($_POST[$key] ?? null)) return null;
        return ($_POST['enc'] ?? '') === '&amp;&quot;' ? htmlspecialchars_decode($_POST[$key], ENT_QUOTES) : $_POST[$key];
    }

    /** The guided fields as they were sent for $type; null when the form had none of them. */
    private static function postedParts(string $type): ?array
    {
        $out = null;
        foreach (PanelDnsResellerRecord::GUIDED[$type] ?? [] as $key => $part) {
            $v = self::typed(strtolower("{$type}_{$key}"));
            if ($v !== null) $out[$key] = mb_substr(mb_scrub($v, 'UTF-8'), 0, 1024);
        }
        return $out;
    }

    /** FORM-KEEP-01: the record form as the customer sent it. */
    private static function postedRecordForm(int $recordId): array
    {
        $p = [];
        foreach (['name' => 'name', 'type' => 'type', 'content' => 'content', 'ttl' => 'ttl', 'priority' => 'priority', 'note' => 'note', 'raw' => 'raw_content'] as $k => $field) {
            $v = self::typed($field);
            if ($v !== null) $p[$k] = mb_substr(mb_scrub($v, 'UTF-8'), 0, 4096);
        }
        $p['parts'] = self::postedParts(strtoupper(trim((string) ($p['type'] ?? '')))) ?? (($p['raw'] ?? '') !== '' ? [] : null);
        return self::recordForm($p, $recordId);
    }

    /**
     * RECORD-FORM-01: without JavaScript the type was changed and "Show the fields for this
     * type" pressed: the same form again, for that type. Nothing is saved.
     */
    private function otherFields(int $zoneId, int $recordId): ?array
    {
        if ((string) ($_POST['show_fields'] ?? '') === '') return null;
        return $this->renderRecords($zoneId, self::postedRecordForm($recordId));
    }

    private function renderZoneCreate(string $name = ''): array
    {
        $available = $this->domainsToAdd();
        $anyName   = PanelDnsResellerHooks::isYes($this->params['configoption12'] ?? '');
        $limits    = $this->limits();
        $total     = (int) ($this->ownZones()['total'] ?? count($this->fetchOwnZones()));
        return $this->page('zone-create', [
            'name'        => $name,
            'available'   => $available,
            'any_name'    => $anyName,
            'show_input'  => $anyName || $name !== '' || $this->domainsUnknown || count($available) >= self::DOMAINS_SHOWN,
            'zones_total' => $total,
            'zones_limit' => $limits['zones'],
            'at_limit'    => $limits['zones'] > 0 && $total >= $limits['zones'],
        ]);
    }

    private function renderZoneImport(?int $zoneId = null, string $text = ''): array
    {
        $zones = array_values(array_filter($this->fetchOwnZones(), 'is_array'));
        $zoneId ??= (int) ($_GET['zone'] ?? 0);
        $chosen = null;
        foreach ($zones as $z) {
            if ((int) ($z['id'] ?? 0) === $zoneId || count($zones) === 1) $chosen = $z;
        }
        return $this->page('zone-import', [
            'zones'            => $zones,
            'chosen'           => $chosen,
            'zone_file'        => $text,
            'import_max'       => self::IMPORT_MAX_CHARS,
            'import_max_label' => PanelDnsResellerLang::number(self::IMPORT_MAX_CHARS),
        ]);
    }

    /** DELETE-CONFIRM-01 (v1.10.0): the page that asks for the domain name before deleting. */
    private function renderZoneDelete(?int $zoneId = null, string $typed = ''): array
    {
        $zone = $this->fetchOwnZone($zoneId ?? (int) ($_GET['zone'] ?? 0));
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        return $this->page('zone-delete', ['zone' => $zone, 'typed' => $typed]);
    }

    /** DELETE-CONFIRM-01: shows the record that is about to be deleted. */
    private function renderRecordDelete(): array
    {
        $zoneId   = (int) ($_GET['zone'] ?? 0);
        $recordId = (int) ($_GET['record'] ?? 0);
        $zone     = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        if ($recordId <= 0) return $this->renderRecords($zoneId);

        $resp = $this->api->get("/api/v1/zones/{$zoneId}/records/{$recordId}");
        if (!$resp['ok'] || !is_array($resp['data'])) {
            return $this->withFlash('error', $this->apiError($resp), $this->renderRecords($zoneId));
        }
        $row = self::recordRow($resp['data'], (string) ($zone['name'] ?? ''));
        if ($row['lock'] !== '') {
            return $this->withFlash('warning', $row['lock'], $this->renderRecords($zoneId));
        }
        return $this->page('record-delete', ['zone' => $zone, 'record' => $row]);
    }

    /**
     * MANAGE-DNS-01 (v1.10.0): ?customAction=domain&dnsdomain=example.com, the link from
     * the customer's domain page. Shows that domain's records, or the add page with the
     * name filled in when it is not here yet. Only this customer's zones are looked at.
     *
     * PANEL-FIRST-01 (v1.11.0): with $portal, a domain that is here opens in the DNS control
     * panel instead. One that is not gets the same add page.
     */
    private function renderDomain(bool $portal = false): array
    {
        $name = strtolower(trim(is_string($_GET['dnsdomain'] ?? null) ? $_GET['dnsdomain'] : ''));
        if (!self::validName($name)) return $this->renderZonesList();

        $resp = $this->api->getAllPages('/api/v1/zones', ['name' => $name, 'sub_client_id' => $this->subClientId], self::ZONES_MAX_PAGES);
        if (!$resp['ok']) {
            return $this->withFlash('error', $this->apiError($resp, self::t('load_failed')), $this->renderZonesList());
        }
        foreach ($resp['data'] as $z) {
            if (is_array($z) && strtolower((string) ($z['name'] ?? '')) === $name
                && (int) ($z['sub_client_id'] ?? 0) === $this->subClientId) {
                $zoneId = (int) ($z['id'] ?? 0);
                return $portal ? $this->signInToZone($zoneId) : $this->renderRecords($zoneId);
            }
        }
        return $this->withFlash('info', self::t('not_here_yet', ['name' => $name]), $this->renderZoneCreate($name));
    }

    /** OWN-DOMAINS-01: at most this many of the customer's domains are offered. */
    const DOMAINS_SHOWN = 100;

    /** @var bool the customer's domains could not be read */ private $domainsUnknown = false;

    /**
     * OWN-DOMAINS-01 (v1.10.0): the customer's Active WHMCS domains that are not here yet,
     * so they can add one with a click. The create still checks ownership (ZONE-OWN-01).
     *
     * @return string[]
     */
    private function domainsToAdd(): array
    {
        try {
            $mine = PanelDnsResellerHooks::activeDomains((int) ($this->params['userid'] ?? 0));
        } catch (\Throwable $e) {
            $this->domainsUnknown = true;
            return [];
        }
        $here = array_map(static fn ($z) => strtolower((string) (is_array($z) ? ($z['name'] ?? '') : '')), $this->fetchOwnZones());
        return array_slice(array_values(array_diff($mine, $here)), 0, self::DOMAINS_SHOWN);
    }

    /** @return array{zones:int, records:int} */
    private function limits(): array
    {
        return $this->limitsCache ??= PanelDnsResellerService::subClientLimits($this->api, $this->subClientId);
    }

    /** @var ?array */ private $limitsCache = null;

    // ── Mutations ────────────────────────────────────────────────────────────

    /** FIX-H4: 253 characters, no empty label, RFC-safe characters only. */
    private static function validName(string $name): bool
    {
        return $name !== '' && strlen($name) <= 253 && !str_contains($name, '..')
            && preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9_\-]|\.[a-zA-Z0-9])*$/D', $name) === 1;
    }

    private function doZoneCreate(): array
    {
        // PanelDNS lower-cases zone names; do it first so the ownership checks compare
        // the name PanelDNS will store.
        $name = strtolower(trim((string) ($_POST['name'] ?? '')));
        if ($name === '') return $this->withFlash('error', self::t('enter_domain'), $this->renderZoneCreate());

        if (!self::validName($name)) {
            return $this->withFlash('error', self::t('not_a_domain'),
                $this->renderZoneCreate(mb_substr(mb_scrub($name, 'UTF-8'), 0, 253)));
        }

        // ZONE-OWN-01 (v1.9.5): only the client's own domains, unless the product allows
        // others — and then never a name inside, above or equal to another customer's zone.
        $refusal = $this->zoneCreateRefusal($name);
        if ($refusal !== null) {
            return $this->withFlash('error', $refusal, $this->renderZoneCreate($name));
        }

        // QUOTA-02 (v1.9.3): no pre-flight summary call. PanelDNS enforces the zone limit
        // itself and answers 422 with a readable message, shown below. The old pre-flight
        // read fields the summary does not return (zones_used, zone_limit), so it never
        // fired, at the cost of one API call per create.
        $resp = PanelDnsResellerHooks::createZone($this->api, $name, $this->subClientId, PanelDnsResellerService::zoneOptions($this->params));

        if (!$resp['ok']) {
            return $this->withFlash('error', $this->zoneCreateError($resp, $name), $this->renderZoneCreate($name));
        }

        $this->zonesCache = null;
        PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        $this->rotateCsrf(); // FIX-M5: rotate token after successful mutation.

        // ZONE-SERVER-01: on no DNS server yet. The zone is kept; staff have been told.
        if (!PanelDnsResellerHooks::zoneIsLive($resp)) {
            $this->flash('warning', self::t('domain_saved', ['name' => $name]));
            return $this->redirectTo('zones');
        }

        // CREATE-WARN-01: what was refused is in the Activity Log, in the API's words.
        if (PanelDnsResellerHooks::createWarnings($resp) !== []) {
            $this->flash('warning', self::t('domain_added_partly', ['name' => $name]));
        } else {
            $this->flash('success', self::t('domain_added', ['name' => $name]));
        }
        $zoneId = (int) ($resp['data']['id'] ?? 0);
        return $zoneId > 0 ? $this->redirectTo('records', $zoneId) : $this->redirectTo('zones');
    }

    /**
     * ZONE-OWN-01/02 (v1.9.5): why this client may not create a zone for $name, or null.
     *
     * Up to 1.9.4 any name that passed the syntax check was sent to PanelDNS, which only
     * refused an exact duplicate in the org. A customer could add `shop.victim.com`, or
     * `victim.com` before its owner did; both sit on the reseller's shared nameservers,
     * which answer from the most specific zone they hold, so the customer took over
     * another customer's names (mail, TLS certificates, phishing).
     *
     * Allowed without further checks: a domain that is Active on this client's own
     * WHMCS account (tbldomains, exact name). A domain whose transfer is still pending
     * is not the client's yet. The service's own Domain field is deliberately NOT
     * proof (ZONE-OWN-05): the customer types it on the order form ("use my existing
     * domain") and WHMCS never verifies it, the same trap as email in v1.9.4.
     *
     * With "Allow Domains Not in This Account" (configoption12) ticked, any
     * other name is allowed unless it equals, contains or sits inside a zone that is
     * not this sub-client's (another sub-client's, or the reseller's own).
     */
    private function zoneCreateRefusal(string $name): ?string
    {
        $userId = (int) ($this->params['userid'] ?? $this->params['clientsdetails']['userid'] ?? 0);

        try {
            $statuses = PanelDnsResellerHooks::clientDomainStatuses($userId, $name);
        } catch (\Throwable $e) {
            $this->logZoneRefusal($name, 'tbldomains lookup failed (' . get_class($e) . ')');
            return self::t('check_failed');
        }

        if (in_array('Active', $statuses, true)) {
            return null;
        }

        // configoption12 — "Allow Domains Not in This Account" (default off).
        if (!PanelDnsResellerHooks::isYes($this->params['configoption12'] ?? '')) {
            if (in_array('Pending Transfer', $statuses, true)) {
                $this->logZoneRefusal($name, 'domain transfer not completed yet');
                return self::t('transfer_pending', ['name' => $name]);
            }
            $this->logZoneRefusal($name, 'not an Active domain on the client\'s account');
            return self::t('not_owned');
        }

        return $this->overlapRefusal($name);
    }

    /**
     * ZONE-OWN-02: refuse $name when a zone that is not this sub-client's is the same
     * name, a parent of it or a child of it. Fails closed: a lookup that errors or is
     * cut short refuses the name.
     *
     * At most three listing calls, however deep the name:
     *   - the 1- and 2-label suffixes (`com`, `example.com`) by exact `?name=`;
     *   - one `?search=` (substring) on the last three labels — or the whole name when it
     *     is shorter — which returns every longer parent, the name itself and every
     *     child, since all of them contain that suffix. Matches are re-checked here, so
     *     an unrelated hit such as `myexample.com` is ignored.
     * Every listing is paged (PanelDNS returns 50 zones per page, ignoring per_page).
     */
    private function overlapRefusal(string $name): ?string
    {
        $labels = explode('.', $name);
        $count  = count($labels);

        $lookups = [];
        for ($n = 1; $n <= min(2, $count - 1); $n++) {
            $parent = implode('.', array_slice($labels, -$n));
            $lookups[] = [['name' => $parent], fn (string $z) => $z === $parent];
        }
        $suffix = implode('.', array_slice($labels, -min(3, $count)));
        $lookups[] = [['search' => $suffix], fn (string $z) => self::namesOverlap($z, $name)];

        foreach ($lookups as [$query, $matches]) {
            $resp = $this->api->getAllPages('/api/v1/zones', $query, self::ZONES_MAX_PAGES);
            if (!$resp['ok'] || !empty($resp['truncated'])) {
                $this->logZoneRefusal($name, 'overlap check failed (' . http_build_query($query) . ', HTTP '
                    . (int) ($resp['status'] ?? 0) . (!empty($resp['truncated']) ? ', truncated' : '') . ')');
                return self::t('check_failed');
            }
            foreach ($resp['data'] as $zone) {
                if (!is_array($zone)) continue;
                $zoneName = strtolower(rtrim(trim((string) ($zone['name'] ?? '')), '.'));
                if ($zoneName === '' || !$matches($zoneName)) continue;
                if ((int) ($zone['sub_client_id'] ?? 0) === $this->subClientId) continue; // this client's own
                $this->logZoneRefusal($name, 'overlaps zone ' . $zoneName . ' (#' . (int) ($zone['id'] ?? 0)
                    . ', sub-client ' . ((int) ($zone['sub_client_id'] ?? 0) ?: 'none (org zone)') . ')');
                return self::t('unavailable');
            }
        }
        return null;
    }

    /**
     * True when two zone names are the same, or one is a parent of the other.
     *
     * @internal public for unit tests.
     */
    public static function namesOverlap(string $a, string $b): bool
    {
        $a = strtolower(rtrim($a, '.'));
        $b = strtolower(rtrim($b, '.'));
        return $a !== '' && $b !== ''
            && ($a === $b || str_ends_with($a, '.' . $b) || str_ends_with($b, '.' . $a));
    }

    /**
     * ZONE-OWN-03: the client-facing line for a failed create. A 409, or a 422 about the
     * name being taken, shows the text `unavailable`, never which names others have; the
     * PanelDNS detail goes to the Activity Log. Everything else (zone limit reached, plan restrictions) is shown as before.
     */
    private function zoneCreateError(array $resp, string $name): string
    {
        $status = (int) ($resp['status'] ?? 0);
        if ($status === 409 || ($status === 422 && self::isNameConflict($resp))) {
            $this->logZoneRefusal($name, 'PanelDNS HTTP ' . $status . ': ' . $this->rawError($resp, '(no message)'));
            return self::t('unavailable');
        }
        if ($status === 404) { // the product's "DNS Server ID"; staff have the detail (ZONE-SERVER-01)
            return self::t('cannot_add');
        }
        return $this->apiError($resp);
    }

    /**
     * A 422 that refuses the name because it is taken or overlaps another zone: a
     * validation error on `name`, or wording such as "already exists" or "unavailable"
     * (PanelDNS's own race-path duplicate, its overlap refusal, or a DNS provider's).
     *
     * @internal public for unit tests.
     */
    public static function isNameConflict(array $resp): bool
    {
        if (is_array($resp['errors'] ?? null) && array_key_exists('name', $resp['errors'])) {
            return true;
        }
        return (bool) preg_match(
            '/already\s+exist|unavailable|not\s+available|overlap|conflict|in\s+use|already\s+been\s+taken|duplicate/i',
            (string) ($resp['error'] ?? '')
        );
    }

    /** ZONE-OWN-03: a refused zone name, with the reason, for the admin Activity Log. */
    private function logZoneRefusal(string $name, string $why): void
    {
        if (!function_exists('logActivity')) return;
        // $name passed the zone-name regex (letters, digits, '-', '_', '.') before this.
        logActivity(
            'PanelDNS: refused zone ' . $name . ' for service #' . (int) ($this->params['serviceid'] ?? 0)
                . ' (sub-client ' . $this->subClientId . '): ' . substr($why, 0, 300),
            (int) ($this->params['userid'] ?? 0)
        );
    }

    /**
     * EXPORT-01: stream the zone's BIND-format text as a file download.
     *
     * GET ?customAction=zone-export&zone={id}  — no POST body needed; uses GET param.
     *
     * The PanelDNS export endpoint returns text/plain, not JSON, so we check
     * HTTP status directly via 'status' in the API response rather than 'ok'
     * (which requires a JSON body with {"ok":true}). The raw body is in 'raw_body'.
     *
     * Outputs headers + body and exits. Never returns to the WHMCS template
     * engine — that's intentional for file downloads. On error (API failure,
     * ownership check, provider not configured), re-renders with a flash message
     * so the client sees a readable error rather than a garbled download.
     */
    private function doZoneExport(): array
    {
        $zoneId = (int) ($_GET['zone'] ?? 0);

        // SEC-OWN: verify this zone belongs to the current sub-client before exporting.
        $zone = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());

        $resp = $this->api->get("/api/v1/zones/{$zoneId}/export");

        // The export endpoint returns text/plain; 'ok' is always false for non-JSON.
        // Accept any 2xx status as success and use 'raw_body' directly.
        $status = (int) ($resp['status'] ?? 0);
        if ($status < 200 || $status >= 300 || trim((string) ($resp['raw_body'] ?? '')) === '') {
            $why = $status >= 400 ? $this->apiError($resp, '') : '';
            return $this->withFlash(
                'error',
                $why !== '' ? self::t('download_failed') . ' ' . $why : self::t('download_not_live'),
                $this->renderRecords($zoneId)
            );
        }

        $body     = self::exportText((string) $resp['raw_body']);
        $zoneName = preg_replace('/[^a-z0-9._-]/i', '_', (string) ($zone['name'] ?? 'zone'));
        $filename = $zoneName . '.zone';

        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($body));
        header('Cache-Control: no-cache, no-store, must-revalidate');
        echo $body;
        exit;
    }

    /**
     * EXPORT-BRAND-01 (v1.10.0): the downloaded file is the customer's, so the "Generated
     * by" comment an older PanelDNS writes at the top is left out.
     *
     * @internal public for unit tests.
     */
    public static function exportText(string $zoneFile): string
    {
        return (string) preg_replace('/^;[ \t]*Generated by PanelDNS[^\r\n]*(\r?\n|$)/mi', '', $zoneFile);
    }

    /**
     * DNSSEC-01: enable or disable DNSSEC signing on a zone.
     *
     * POST ?customAction=do-dnssec-toggle with zone_id + enable (1|0).
     * Calls POST /api/v1/zones/{zone}/dnssec {"enable": bool}.
     *
     * DNSSEC-OFF-01 (v1.10.0): the DS record at the registrar has to go first, or the domain
     * stops working for everyone who checks DNSSEC. So switching off needs the customer to
     * tick that it is gone (`ds_removed`), and PanelDNS may keep the domain signed until the
     * registry has dropped it (`disable_pending`), which is said instead of "disabled".
     */
    private function doDnssecToggle(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        if (!$this->fetchOwnZone($zoneId)) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }

        $enable = isset($_POST['enable']) && (string) $_POST['enable'] === '1';
        if (!$enable && (string) ($_POST['ds_removed'] ?? '') !== '1') {
            return $this->withFlash('error', self::t('dnssec_ds_first'), $this->renderRecords($zoneId));
        }

        $resp = $this->api->post("/api/v1/zones/{$zoneId}/dnssec", [
            'enable' => $enable,
        ]);

        $this->forgetDnssecStatus($zoneId);

        if (!$resp['ok']) {
            return $this->withFlash('error', self::t($enable ? 'dnssec_not_on' : 'dnssec_not_off') . ' ' . $this->apiError($resp), $this->renderRecords($zoneId));
        }

        $this->rotateCsrf();
        if ($enable) {
            $this->flash('success', self::t('dnssec_now_on'));
        } elseif (!empty($resp['data']['disable_pending']) || !empty($resp['data']['enabled'])) {
            $this->flash('info', self::t('dnssec_waiting'));
        } else {
            $this->flash('success', self::t('dnssec_now_off'));
        }
        return $this->redirectTo('records', $zoneId);
    }

    /**
     * DNSSEC-01: fetch the current DNSSEC state for a zone.
     *
     * Returns null if the zone has no provider or the provider doesn't support
     * DNSSEC (any non-2xx response). Callers must guard on null before using.
     *
     * @return array{enabled: bool, algorithm: string|null, ds_records: string[], last_synced: string, disable_pending: bool}|null
     */
    private function fetchDnssecStatus(int $zoneId): ?array
    {
        // RATE-CALLS-01: cache the answer (supported or not) for 5 minutes; dropped on
        // toggle and import.
        $key = $this->dnssecCacheKey($zoneId);
        try {
            if (class_exists('\WHMCS\Cache\Store')) {
                $hit = (new \WHMCS\Cache\Store)->get($key);
                if (is_array($hit) && array_key_exists('v', $hit)) return $hit['v'];
            }
        } catch (\Throwable $e) { /* live call */ }

        $resp  = $this->api->get("/api/v1/zones/{$zoneId}/dnssec");
        $state = null;
        $d = $resp['ok'] ? ($resp['data'] ?? null) : null;
        if (is_array($d)) {
            $state = [
                'enabled'        => (bool) ($d['enabled'] ?? false),
                'algorithm'      => (isset($d['algorithm']) && $d['algorithm'] !== '') ? (string) $d['algorithm'] : null,
                'ds_records'     => is_array($d['ds_records'] ?? null) ? array_values($d['ds_records']) : [],
                'last_synced'    => PanelDnsResellerText::date(is_string($d['last_synced_at'] ?? null) ? $d['last_synced_at'] : null),
                // DNSSEC-OFF-01: asked to switch off, waiting for the registrar.
                'disable_pending' => !empty($d['disable_pending']),
            ];
        }

        // Only real answers are cached — not a rate limit or a network failure.
        if ($resp['ok'] || in_array((int) $resp['status'], [404, 422], true)) {
            try {
                if (class_exists('\WHMCS\Cache\Store')) {
                    (new \WHMCS\Cache\Store)->put($key, ['v' => $state], self::TTL_DNSSEC);
                }
            } catch (\Throwable $e) { /* swallow */ }
        }
        return $state;
    }

    private function dnssecCacheKey(int $zoneId): string
    {
        return 'paneldns-dnssec:' . $this->api->identityHash() . ':' . $zoneId;
    }

    private function forgetDnssecStatus(int $zoneId): void
    {
        try {
            if (class_exists('\WHMCS\Cache\Store')) {
                (new \WHMCS\Cache\Store)->put($this->dnssecCacheKey($zoneId), null, 1);
            }
        } catch (\Throwable $e) { /* swallow */ }
    }

    /**
     * IMPORT-01 (v1.9.3): POST /api/v1/zones/{id}/import takes `zone_file` (max 51,200)
     * and answers {"ok": true, "data": null}. Up to 1.9.2 the module posted `bind`, so
     * every import failed validation with a 422, and it read a `data.imported` count the
     * endpoint never returns.
     */
    private function doZoneImport(): array
    {
        $zoneId   = (int) ($_POST['zone_id'] ?? 0);
        // `bind` was the form field's name up to 1.9.2; accept it from a cached page.
        $zoneText = self::typed('zone_file') ?? (string) ($_POST['bind'] ?? '');
        $keep     = mb_substr(mb_scrub($zoneText, 'UTF-8'), 0, self::IMPORT_MAX_CHARS * 2); // FORM-KEEP-01

        if ($zoneId <= 0) return $this->withFlash('error', self::t('choose_first'), $this->renderZoneImport(0, $keep));
        // SEC-H9: ownership check BEFORE the size cap — a client must not be able to make
        // the module do work for a zone ID they do not own.
        if (!$this->fetchOwnZone($zoneId)) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZoneImport(0));
        }

        try {
            $payload = self::buildImportPayload($zoneText);
        } catch (\InvalidArgumentException $e) {
            return $this->withFlash('error', $e->getMessage(), $this->renderZoneImport($zoneId, $keep));
        }

        // IMPORT-CONFIRM-01 (v1.10.0): an import can replace what is there, so it is asked first.
        if ((string) ($_POST['replace_ok'] ?? '') !== '1') {
            return $this->withFlash('error', self::t('import_tick'),
                $this->renderZoneImport($zoneId, $keep));
        }

        $resp = $this->api->post("/api/v1/zones/{$zoneId}/import", $payload);

        if (!$resp['ok']) {
            return $this->withFlash('error', self::t('import_failed') . ' ' . $this->apiError($resp), $this->renderZoneImport($zoneId, $keep));
        }

        $this->forgetDnssecStatus($zoneId);
        PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        $this->rotateCsrf(); // FIX-M5: rotate token after successful mutation.
        $this->flash('success', self::t('import_done'));
        return $this->redirectTo('records', $zoneId);
    }

    /**
     * The import request body — checks the text is present, UTF-8, and at most
     * IMPORT_MAX_CHARS characters (IMPORT-CHARS-01).
     *
     * @throws \InvalidArgumentException with a client-readable message
     * @internal public for unit tests.
     */
    public static function buildImportPayload(string $zoneText): array
    {
        if (trim($zoneText) === '') {
            throw new \InvalidArgumentException(self::t('import_empty'));
        }
        // The body is sent as JSON, which refuses invalid UTF-8 (the request went out with
        // no zone_file and PanelDNS answered "required"), and characters are only countable
        // in valid UTF-8.
        if (!mb_check_encoding($zoneText, 'UTF-8')) {
            throw new \InvalidArgumentException(self::t('import_utf8'));
        }
        $chars = mb_strlen($zoneText, 'UTF-8');
        if ($chars > self::IMPORT_MAX_CHARS) {
            throw new \InvalidArgumentException(self::t('import_too_large', [
                'count' => PanelDnsResellerLang::number($chars),
                'max'   => PanelDnsResellerLang::number(self::IMPORT_MAX_CHARS),
            ]));
        }
        return ['zone_file' => $zoneText];
    }

    private function doZoneDelete(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $zone   = $zoneId > 0 ? $this->fetchOwnZone($zoneId) : null;
        if (!$zone) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }

        // DELETE-CONFIRM-01 (v1.10.0): the website and email go with the domain's DNS, so
        // its name has to be typed. Up to 1.9.9 one OK in a browser prompt was enough.
        $typed = mb_substr(mb_scrub(trim((string) ($_POST['confirm_name'] ?? '')), 'UTF-8'), 0, 253);
        $name  = strtolower((string) ($zone['name'] ?? ''));
        if ($name === '' || strtolower(rtrim($typed, '.')) !== $name) {
            return $this->withFlash('error', self::t('name_mismatch'), $this->renderZoneDelete($zoneId, $typed));
        }

        $resp = $this->api->delete("/api/v1/zones/{$zoneId}");
        if (!$resp['ok']) {
            return $this->withFlash('error', self::t('domain_not_deleted') . ' ' . $this->apiError($resp), $this->renderZonesList());
        }

        $this->zonesCache = null;
        PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        $this->rotateCsrf(); // FIX-M5: rotate token after successful mutation.
        // DELETE-WARN-01 (v1.9.7): a 200 can carry a `warning`: deleted in PanelDNS, but its
        // DNS server refused, and PanelDNS's nightly purge retries. Say that, not "deleted".
        // The warning itself names DNS servers, so it goes to the Activity Log.
        $warning = PanelDnsResellerHooks::responseWarning($resp);
        if ($warning !== null) {
            if (function_exists('logActivity')) {
                logActivity("PanelDNS: zone {$name} was deleted for service #" . (int) ($this->params['serviceid'] ?? 0)
                    . ', with a warning: ' . substr($warning, 0, 300), (int) ($this->params['userid'] ?? 0));
            }
            $this->flash('warning', self::t('domain_removed_later', ['name' => $name]));
        } else {
            $this->flash('success', self::t('domain_removed', ['name' => $name]));
        }
        return $this->redirectTo('zones');
    }

    private function doRecordCreate(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        if (!$this->fetchOwnZone($zoneId)) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }

        $again = $this->otherFields($zoneId, 0);
        if ($again !== null) return $again;

        try {
            $payload = $this->recordPayloadFromPost();
        } catch (\InvalidArgumentException $e) {
            return $this->withFlash('error', $e->getMessage(), $this->renderRecords($zoneId, self::postedRecordForm(0)));
        }
        $resp = $this->api->customerWrite('POST', "/api/v1/zones/{$zoneId}/records", $payload);

        if (!$resp['ok']) {
            return $this->withFlash('error', self::t('record_not_added') . ' ' . $this->apiError($resp),
                $this->renderRecords($zoneId, self::postedRecordForm(0)));
        }
        return $this->recordSaved($resp, self::t('record_added') . ' ' . self::t('spread'), $zoneId);
    }

    private function doRecordUpdate(): array
    {
        $zoneId   = (int) ($_POST['zone_id'] ?? 0);
        $recordId = (int) ($_POST['record_id'] ?? 0);
        if (!$this->fetchOwnZone($zoneId) || $recordId <= 0) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }

        $again = $this->otherFields($zoneId, $recordId);
        if ($again !== null) return $again;

        // FIX-H3 / RATE-CALLS-01: the record-belongs-to-zone check is PanelDNS's own:
        // PATCH /zones/{zone}/records/{record} finds the record WHERE zone_id = {zone}
        // and answers 404 otherwise, and the zone was just verified as this client's.
        // The separate GET of the record that used to precede it was a redundant call.
        try {
            $payload = $this->recordPayloadFromPost(true);
        } catch (\InvalidArgumentException $e) {
            return $this->withFlash('error', $e->getMessage(), $this->renderRecords($zoneId, self::postedRecordForm($recordId)));
        }
        $resp = $this->api->customerWrite('PATCH', "/api/v1/zones/{$zoneId}/records/{$recordId}", $payload);

        if (!$resp['ok']) {
            // EDIT-MODE-01 (v1.10.0): stay on this record. Up to 1.9.9 the form went back to
            // "Add a record", so trying again made a second record.
            return $this->withFlash('error', self::t('record_not_saved') . ' ' . $this->apiError($resp),
                $this->renderRecords($zoneId, self::postedRecordForm($recordId)));
        }
        return $this->recordSaved($resp, self::t('record_saved') . ' ' . self::t('spread'), $zoneId);
    }

    private function doRecordDelete(): array
    {
        $zoneId   = (int) ($_POST['zone_id'] ?? 0);
        $recordId = (int) ($_POST['record_id'] ?? 0);
        if (!$this->fetchOwnZone($zoneId) || $recordId <= 0) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }

        // FIX-H3: DELETE /zones/{zone}/records/{record} is scoped to the zone server-side
        // (404 for a record of another zone) — see doRecordUpdate().
        $resp = $this->api->customerWrite('DELETE', "/api/v1/zones/{$zoneId}/records/{$recordId}");
        if (!$resp['ok']) {
            return $this->withFlash('error', self::t('record_not_deleted') . ' ' . $this->apiError($resp), $this->renderRecords($zoneId));
        }
        return $this->recordSaved($resp, self::t('record_deleted') . ' ' . self::t('spread'), $zoneId);
    }

    /**
     * APPROVAL-01 (v1.10.0): 202 means PanelDNS has put the change in its approval queue
     * (the token belongs to an "editor" and approvals are on). Nothing has changed yet, so
     * it must not say "Record added".
     */
    private function recordSaved(array $resp, string $done, int $zoneId): array
    {
        $this->rotateCsrf(); // FIX-M5: rotate token after successful mutation.
        if ((int) $resp['status'] === 202) {
            $this->flash('info', self::t('approval_wait'));
        } else {
            $this->flash('success', $done);
        }
        return $this->redirectTo('records', $zoneId);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Verify a zone belongs to this customer before any mutation. Memoised per request:
     * a mutation followed by its re-render used to look the same zone up twice.
     */
    private function fetchOwnZone(int $zoneId): ?array
    {
        if ($zoneId <= 0) return null;
        if (array_key_exists($zoneId, $this->zoneCache)) return $this->zoneCache[$zoneId];

        $resp = $this->api->get("/api/v1/zones/{$zoneId}");
        $z = $resp['ok'] ? ($resp['data'] ?? null) : null;
        if (!is_array($z) || (int) ($z['sub_client_id'] ?? 0) !== $this->subClientId) {
            $z = null;
        }
        return $this->zoneCache[$zoneId] = $z;
    }

    /**
     * This customer's zones, every page (PAGING-01), memoised per request.
     *
     * @return array{ok:bool, data:array, error:?string, total:?int, truncated:bool}
     */
    private function ownZones(): array
    {
        if ($this->zonesCache === null) {
            $this->zonesCache = $this->api->getAllPages(
                '/api/v1/zones',
                ['sub_client_id' => $this->subClientId],
                self::ZONES_MAX_PAGES
            );
        }
        return $this->zonesCache;
    }

    /** Zones belonging to this customer (for the import picker). */
    private function fetchOwnZones(): array
    {
        return $this->ownZones()['data'];
    }

    /** RECORD-FORM-01: the posted record for the API. @throws \InvalidArgumentException */
    private function recordPayloadFromPost(bool $update = false): array
    {
        $type    = strtoupper(trim((string) self::typed('type')));
        $content = (string) self::typed('content');
        if (isset(PanelDnsResellerRecord::GUIDED[$type])) {
            // One line of raw text wins; then the fields; then a Value sent without either
            // (the type was changed and JavaScript is off).
            $raw   = trim((string) self::typed('raw_content'));
            $parts = self::postedParts($type);
            if ($raw !== '') {
                $content = $raw;
            } elseif ($parts !== null) {
                $content = PanelDnsResellerRecord::join($type, $parts);
            }
        }
        return PanelDnsResellerRecord::payload([
            'type'     => $type,
            'name'     => self::typed('name'),
            'content'  => $content,
            'ttl'      => self::typed('ttl'),
            'priority' => self::typed('priority'),
            'note'     => self::typed('note'),
        ], $update);
    }

    // ── Flash + redirect (full page POST/redirect pattern) ───────────────────

    /**
     * SEC-L03: start the session if WHMCS has not (it normally has), without @ — but
     * only while it can still be started: once output has gone out session_start()
     * cannot succeed and would only raise a warning.
     */
    private function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }

    /** A message for the NEXT page (after a redirect). Plain text: the templates escape it. */
    private function flash(string $type, string $msg): void
    {
        // SEC-L03: avoid @session_start() — masks misconfig and hides session errors.
        $this->ensureSession();
        // FIX-M1: cap flash message length — prevents excessively long API errors
        // from leaking to the client area.
        $_SESSION['paneldns_flash'] = ['type' => $type, 'msg' => mb_substr($msg, 0, 512)];
    }

    /** FIX-M17: extract and cap API error strings before use in flash messages. */
    private function apiError(array $resp, ?string $fallback = null): string
    {
        return self::clientError($resp, $fallback ?? self::t('refused'), 'embedded:service#' . (int) ($this->params['serviceid'] ?? 0));
    }

    /** The PanelDNS error text, capped — for the admin's logs only. */
    private function rawError(array $resp, string $fallback = 'unknown'): string
    {
        $e = (string) ($resp['error'] ?? '');
        return substr($e !== '' ? $e : $fallback, 0, 256);
    }

    /**
     * ERR-LEAK-01 (v1.9.6): the text a CLIENT may see for a failed PanelDNS call.
     *
     * No answer (status 0) or HTTP 5xx: the text `server_error`, with the detail written to the
     * module log. PanelDNS passes DNS-provider exception text through on those (zone
     * export and import answer 502 with the provider's message), which can name internal
     * hosts, paths and provider responses. Up to 1.9.5 it reached the client verbatim.
     *
     * CLIENT-TEXT-01 (v1.10.0): a 4xx (validation, a limit, a rate limit) is written for the
     * reseller, so PanelDnsResellerText::forApiError() puts it in the customer's words. The
     * original goes to the module log whenever the customer reads something else.
     *
     * @internal public for unit tests; also used for the client SSO error.
     */
    public static function clientError(array $resp, string $fallback, string $context = 'client'): string
    {
        $status = (int) ($resp['status'] ?? 0);
        $detail = (string) ($resp['error'] ?? '');
        $shown  = $status === 0 || $status >= 500
            ? self::t('server_error')
            : PanelDnsResellerText::forApiError($resp, $fallback);
        if ($shown !== $detail && function_exists('logModuleCall')) {
            logModuleCall('paneldnsreseller', 'client-error:' . $context, ['status' => $status], substr($detail, 0, 1000), '');
        }
        return $shown;
    }

    private function popFlash(): ?array
    {
        // SEC-L03: avoid @session_start() — masks misconfig and hides session errors.
        $this->ensureSession();
        $f = $_SESSION['paneldns_flash'] ?? null;
        unset($_SESSION['paneldns_flash']);
        return $f;
    }

    /** A message on the page being shown now. */
    private function withFlash(string $type, string $msg, array $renderResult): array
    {
        $renderResult['vars']['flash'] = ['type' => $type, 'msg' => mb_substr($msg, 0, 512)];
        return $renderResult;
    }

    /**
     * @internal test seam: called with the URL instead of sending the redirect.
     * @var null|\Closure
     */
    public static $redirect = null;

    /** The address of a DNS page, scrolled to the DNS section. Pure. */
    public static function pageUrl(int $serviceId, string $action, array $query = []): string
    {
        return 'clientarea.php?' . http_build_query(['action' => 'productdetails', 'id' => $serviceId, 'customAction' => $action] + $query)
            . '#dns-manager';
    }

    /** pageUrl() with WHMCS's System URL in front, when WHMCS gives it. */
    public static function absolutePageUrl(int $serviceId, string $action): string
    {
        $base = PanelDnsResellerWelcomeMail::servicePageUrl($serviceId);
        $page = self::pageUrl($serviceId, $action);
        return $base === '' ? $page : substr($base, 0, (int) strpos($base, 'clientarea.php')) . $page;
    }

    /**
     * REDIRECT-02 (v1.10.0): after a change, send the browser to the page with a GET, so a
     * refresh does not send the form again. The message waits in the session. WHMCS has no
     * return value for this, so the module sends the header itself; WHMCS has not printed
     * anything when it calls ClientArea. If something else has, the page is rendered here
     * instead, as it always was up to 1.9.9.
     */
    private function redirectTo(string $action, ?int $zoneId = null, array $query = []): array
    {
        $url = self::pageUrl((int) $this->params['serviceid'], $action, ($zoneId !== null ? ['zone' => $zoneId] : []) + $query);
        if (self::$redirect !== null) {
            (self::$redirect)($url);
        } elseif (!headers_sent() && PHP_SAPI !== 'cli') {
            header('Location: ' . $url, true, 303);
            exit;
        }
        return match ($action) {
            'records'     => $this->renderRecords($zoneId),
            'scan'        => $this->renderScan($zoneId),
            'nameservers' => $this->renderNameservers($zoneId),
            'history'     => $this->renderHistory($zoneId),
            'redirects'   => $this->renderRedirects($zoneId),
            default       => $this->renderZonesList(),
        };
    }

    // ── CSRF ─────────────────────────────────────────────────────────────────

    /**
     * Generate a per-session CSRF token tied to the customer's WHMCS session
     * and the specific service ID. Bound to service so a leaked token
     * from one product can't be used to mutate another's DNS.
     */
    private function csrfToken(): string
    {
        // SEC-L03: avoid @session_start() — masks misconfig and hides session errors.
        $this->ensureSession();
        $key = 'paneldns_csrf_' . (int) $this->params['serviceid'];
        if (empty($_SESSION[$key])) {
            $_SESSION[$key] = bin2hex(random_bytes(24));
        }
        return $_SESSION[$key];
    }

    /**
     * FIX-M5: rotate the CSRF token after each successful mutation to prevent
     * replay attacks on the same token. The new token is stored in session so the
     * next page render picks it up via csrfToken().
     */
    private function rotateCsrf(): void
    {
        $this->ensureSession();
        $key = 'paneldns_csrf_' . (int) $this->params['serviceid'];
        $_SESSION[$key] = bin2hex(random_bytes(24));
    }

    private function csrfValid(): bool
    {
        // SEC-L03: avoid @session_start() — masks misconfig and hides session errors.
        $this->ensureSession();
        $expected = $_SESSION['paneldns_csrf_' . (int) $this->params['serviceid']] ?? '';
        $supplied = $_POST['csrf'] ?? '';
        return is_string($expected) && $expected !== '' && is_string($supplied) && hash_equals($expected, $supplied);
    }

    /**
     * FORM-EXPIRED-01 (v1.10.0): a POST without the current security code changes nothing
     * and shows the form again with a message. Up to 1.9.9 it ended in a bare white page.
     *
     * What was typed is put back only when the browser says the form came from this site
     * (Sec-Fetch-Site), so another site cannot fill in a form for the customer to send.
     */
    private function expiredForm(string $action): array
    {
        $msg    = self::t('form_expired');
        $own    = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin';
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $page   = match ($action) {
            'do-zone-create' => $this->renderZoneCreate($own ? mb_substr(mb_scrub((string) ($_POST['name'] ?? ''), 'UTF-8'), 0, 253) : ''),
            'do-zone-import' => $this->renderZoneImport($zoneId, $own ? mb_substr(mb_scrub(self::typed('zone_file') ?? '', 'UTF-8'), 0, self::IMPORT_MAX_CHARS * 2) : ''),
            'do-zone-delete' => $this->renderZoneDelete($zoneId),
            'do-record-create', 'do-record-update', 'do-record-delete', 'do-dnssec-toggle' => $this->renderRecords(
                $zoneId,
                $own && in_array($action, ['do-record-create', 'do-record-update'], true)
                    ? self::postedRecordForm($action === 'do-record-update' ? (int) ($_POST['record_id'] ?? 0) : 0)
                    : null
            ),
            'do-scan', 'do-scan-add' => $this->renderScan($zoneId),
            'do-email' => $this->renderEmail($zoneId, $own ? self::postedEmail() : []),
            'do-nameservers', 'do-ns-check' => $this->renderNameservers($zoneId),
            'do-undo' => $this->renderHistory($zoneId),
            'do-redirect-create' => $this->renderRedirects($zoneId, $own ? self::postedRedirect(0) : null),
            'do-redirect-update' => $this->renderRedirects($zoneId, $own ? self::postedRedirect((int) ($_POST['redirect_id'] ?? 0)) : null),
            'do-redirect-delete' => $this->renderRedirects($zoneId),
            default => $this->renderZonesList(),
        };
        return $this->withFlash('warning', $msg, $page);
    }
}
