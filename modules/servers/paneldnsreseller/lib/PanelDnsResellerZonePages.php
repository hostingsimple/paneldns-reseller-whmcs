<?php

/**
 * HISTORY-01, REDIRECTS-01, ZONE-INFO-01, ZONE-LINK-01 (v1.10.0): what else a customer can
 * see and do for one domain. Its change history with undo, web redirects, when its security
 * certificates end, how many DNS lookups it gets, and a link that opens it in the DNS control
 * panel.
 *
 * Each needs a recent PanelDNS, and some need the reseller's plan to include them. Where
 * PanelDNS answers 404 the feature is not there: its links are not shown, and there is never
 * an error on a customer's page (offered()).
 *
 * Part of PanelDnsEmbeddedDnsManager: the same request limit, security code, ownership check
 * (fetchOwnZone) and messages. Every zone id in here is checked with fetchOwnZone() before
 * the first call that uses it.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

trait PanelDnsResellerZonePages
{
    /** Changes on one page of the history. */
    private const HISTORY_SHOWN = 25;

    /** offered(): how long a yes and a no are remembered. */
    private const TTL_OFFERED     = 3600;
    private const TTL_NOT_OFFERED = 900;

    /** ZONE-INFO-01: PanelDNS checks certificates once a day; the counts are per minute. */
    private const TTL_ZONE_INFO = 900;

    /** Labels between a redirect's address and its domain (REDIRECT-ZONE-01). */
    private const MAX_LABELS_BELOW = 5;

    // ── What this PanelDNS offers ────────────────────────────────────────────

    /**
     * Does PanelDNS answer this path? Asked once an hour for a server's API token, not for
     * each customer. When PanelDNS is busy or down, the link is hidden and asked again a
     * minute later, so a slow PanelDNS does not hold up every page.
     */
    private function offered(string $feature, string $path, array $query): bool
    {
        $known = self::cached($this->offerKey($feature));
        if (is_int($known)) return $known === 1;

        $resp   = $this->api->get($path, $query);
        $status = (int) ($resp['status'] ?? 0);
        $this->rememberOffer($feature, (bool) $resp['ok'], $resp['ok'] || in_array($status, [403, 404], true) ? null : 60);
        return (bool) $resp['ok'];
    }

    private function rememberOffer(string $feature, bool $yes, ?int $seconds = null): void
    {
        self::cache($this->offerKey($feature), $yes ? 1 : 0, $seconds ?? ($yes ? self::TTL_OFFERED : self::TTL_NOT_OFFERED));
    }

    private function offerKey(string $feature): string
    {
        return "paneldns-offers-{$feature}:" . $this->api->identityHash();
    }

    /** What the page of records shows about these features. $zone comes from fetchOwnZone(). */
    private function zoneExtras(array $zone, bool $live): array
    {
        $id = (int) ($zone['id'] ?? 0);
        if ($id <= 0) return ['has_history' => false, 'has_redirects' => false, 'certificates' => [], 'cert_short' => '', 'lookups' => ''];
        $certificates = $live ? $this->certificates($zone) : [];
        $bad          = array_column(array_filter($certificates, static fn (array $c): bool => $c['bad']), 'short');
        return $this->zoneOffers($zone, $live) + [
            'certificates'  => $certificates,
            // PHONE-FIRST-01: one line on a phone; it opens to the full text.
            'cert_short'    => count($bad) > 1 ? self::t('cert_many', ['count' => (string) count($bad)]) : (string) ($bad[0] ?? ''),
            'lookups'       => $live ? $this->lookups($id) : '',
        ];
    }

    /** @return array{has_history:bool, has_redirects:bool} */
    private function zoneOffers(array $zone, bool $live): array
    {
        $id = (int) ($zone['id'] ?? 0);
        return [
            'has_history'   => $id > 0 && $this->offered('history', "/api/v1/zones/{$id}/changes", ['per_page' => 1]),
            'has_redirects' => $id > 0 && $live && $this->offered('redirects', '/api/v1/url-redirects', ['zone_id' => $id, 'per_page' => 1]),
        ];
    }

    // ── HISTORY-01: change history and undo ──────────────────────────────────

    /** GET /api/v1/zones/{id}/changes: the last 90 days, newest first. */
    private function renderHistory(?int $zoneId = null, ?int $pageNo = null): array
    {
        $zoneId ??= (int) ($_GET['zone'] ?? 0);
        $zone     = $zoneId > 0 ? $this->fetchOwnZone($zoneId) : null;
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());

        $pageNo ??= self::search()['page'];
        $resp = $this->api->get("/api/v1/zones/{$zoneId}/changes", ['page' => $pageNo, 'per_page' => self::HISTORY_SHOWN]);
        if (!$resp['ok'] && (int) $resp['status'] === 404) {
            $this->rememberOffer('history', false);
            return $this->renderRecords($zoneId);
        }

        $rows = [];
        foreach ($resp['ok'] && is_array($resp['data']) ? $resp['data'] : [] as $row) {
            if (is_array($row)) $rows[] = self::changeRow($row, (string) ($zone['name'] ?? ''));
        }
        if ($resp['ok']) $this->rememberOffer('history', true);
        return $this->page('zone-history', [
            'has_history' => true,
            'zone'    => $zone,
            'changes' => $rows,
            'pager'   => self::pager((int) ($resp['meta']['total'] ?? count($rows)), self::HISTORY_SHOWN, $pageNo),
            'error'   => $resp['ok'] ? null : $this->apiError($resp, self::t('load_failed')),
        ]);
    }

    /** One change as the template shows it: only our own words and the customer's own records. */
    private static function changeRow(array $row, string $zoneName): array
    {
        $before = is_array($row['before'] ?? null) ? $row['before'] : null;
        $after  = is_array($row['after'] ?? null) ? $row['after'] : null;
        $name   = (string) ($row['name'] ?? $after['name'] ?? $before['name'] ?? '');
        $ttl    = $before !== null && $after !== null && ($before['ttl'] ?? null) !== ($after['ttl'] ?? null);
        $side   = static function (?array $r) use ($ttl): ?array {
            if ($r === null) return null;
            $type = strtoupper((string) ($r['type'] ?? ''));
            return [
                'type'     => $type,
                'content'  => (string) ($r['content'] ?? ''),
                'priority' => in_array($type, PanelDnsResellerText::PRIORITY_TYPES, true) ? (string) ($r['priority'] ?? '') : '',
                'ttl'      => $ttl ? (string) ($r['ttl'] ?? '') : '',
            ];
        };
        // A rename shows both names; else the name is in the row already.
        $renamed = $before !== null && $after !== null && ($before['name'] ?? '') !== ($after['name'] ?? '');

        return [
            'id'      => (int) ($row['id'] ?? 0),
            'when'    => PanelDnsResellerText::date(is_string($row['at'] ?? null) ? $row['at'] : null),
            'did'     => self::t(match ((string) ($row['action'] ?? '')) {
                'record.created' => 'hist_added',
                'record.deleted' => 'hist_deleted',
                default          => 'hist_changed',
            }),
            'who'     => self::t(match ((string) ($row['made_by'] ?? '')) {
                'you'      => 'hist_you',
                'provider' => 'hist_team',
                'system'   => 'hist_auto',
                default    => 'hist_other',
            }),
            'type'    => strtoupper((string) ($row['type'] ?? '')),
            'host'    => self::hostOf($name, $zoneName),
            'was'     => $renamed ? self::hostOf((string) $before['name'], $zoneName) : '',
            'before'  => $side($before),
            'after'   => $side($after),
            'is_undo' => !empty($row['undo_of']),
            'undo'    => ($row['can_undo'] ?? false) === true && (int) ($row['id'] ?? 0) > 0,
            'why_not' => match ((string) ($row['undo_blocked'] ?? '')) {
                'changed_since'  => self::t('hist_changed_since'),
                'already_undone' => self::t('hist_undone_before'),
                'protected'      => self::t('hist_locked'),
                default          => '',
            },
        ];
    }

    private static function hostOf(string $name, string $zoneName): string
    {
        return $name === '' || $name === '@' ? $zoneName : $name . '.' . $zoneName;
    }

    /**
     * POST /api/v1/zones/{id}/changes/{change}/undo. PanelDNS looks the change up inside this
     * zone, and only undoes it when the record is still as that change left it.
     */
    private function doUndo(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        if (!$this->fetchOwnZone($zoneId)) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }
        $pageNo = max(1, min(1000, (int) ($_POST['dnspage'] ?? 1)));
        $change = PanelDnsResellerHooks::parseId($_POST['change_id'] ?? null);
        if ($change === null) {
            return $this->withFlash('error', self::t('not_found'), $this->renderHistory($zoneId, $pageNo));
        }

        $resp = $this->api->customerWrite('POST', "/api/v1/zones/{$zoneId}/changes/{$change}/undo");
        if (!$resp['ok']) {
            $why = (int) $resp['status'] === 409 ? match (PanelDnsResellerApi::reason($resp)) {
                'changed_since'  => self::t('undo_changed_since'),
                'already_undone' => self::t('undo_already'),
                'not_undoable'   => self::t('undo_not_possible'),
                'undo_pending'   => self::t('undo_waiting'),
                default          => self::t('refused'),
            } : $this->apiError($resp);
            return $this->withFlash('error', self::t('undo_failed') . ' ' . $why, $this->renderHistory($zoneId, $pageNo));
        }

        $this->rotateCsrf();
        PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        // APPROVAL-01: 202 is not done yet.
        (int) $resp['status'] === 202
            ? $this->flash('info', self::t('undo_approval'))
            : $this->flash('success', self::t('undo_done') . ' ' . self::t('spread'));
        return $this->redirectTo('history', $zoneId, $pageNo > 1 ? ['dnspage' => $pageNo] : []);
    }

    // ── REDIRECTS-01: web redirects ──────────────────────────────────────────

    /**
     * REDIRECT-ZONE-01: the web redirects of this zone. PanelDNS keeps them for the whole
     * account, so each row must name this zone: whatever else comes back is left out.
     *
     * @return array{ok:bool, resp:array, rows:list<array>}
     */
    private function zoneRedirects(int $zoneId): array
    {
        $resp = $this->api->getAllPages('/api/v1/url-redirects', ['zone_id' => $zoneId, 'per_page' => 100], 5);
        return ['ok' => (bool) $resp['ok'], 'resp' => $resp, 'rows' => array_values(array_filter(
            is_array($resp['data']) ? $resp['data'] : [],
            static fn ($r): bool => is_array($r) && self::isOfZone($r, $zoneId)
        ))];
    }

    private static function isOfZone(array $redirect, int $zoneId): bool
    {
        $id = $redirect['zone_id'] ?? null;
        return $zoneId > 0 && (is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id === $zoneId;
    }

    /** @param array|null $form the form as it was sent, after a failure */
    private function renderRedirects(?int $zoneId = null, ?array $form = null): array
    {
        $zoneId ??= (int) ($_GET['zone'] ?? 0);
        $zone     = $zoneId > 0 ? $this->fetchOwnZone($zoneId) : null;
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());

        $list = $this->zoneRedirects($zoneId);
        if (!$list['ok'] && (int) $list['resp']['status'] === 404) {
            $this->rememberOffer('redirects', false);
            return $this->renderRecords($zoneId);
        }

        $editId = $form === null ? (int) ($_GET['edit'] ?? 0) : (int) $form['id'];
        $rows   = [];
        $gone   = $editId > 0 && $list['ok'];
        foreach ($list['rows'] as $r) {
            $row = self::redirectRow($r);
            if ($editId > 0 && $row['id'] === $editId) {
                $gone = false;
                // The address and the kind never come from the form.
                $form = ['host' => $row['host'], 'parked' => $row['parked'], 'enabled' => $form === null ? $row['enabled'] : $form['enabled']] + ($form ?? [
                    'id' => $editId, 'name' => '', 'target' => $row['target'], 'code' => $row['code'], 'keep_path' => $row['keep_path'], 'keep_query' => $row['keep_query'],
                ]);
            }
            $rows[] = $row;
        }
        if ($gone) $form = null;
        $form ??= ['id' => 0, 'name' => '', 'target' => '', 'code' => 301, 'keep_path' => false, 'keep_query' => false, 'enabled' => true];

        if ($list['ok']) $this->rememberOffer('redirects', true);
        $page = $this->page('zone-redirects', [
            'has_redirects' => true,
            'zone'      => $zone,
            'zone_live' => PanelDnsResellerHooks::zoneIsLive(['data' => $zone]),
            'redirects' => $rows,
            'form'      => $form + ['host' => '', 'parked' => false],
            'error'     => $list['ok'] ? null : $this->apiError($list['resp'], self::t('load_failed')),
        ]);
        return $gone ? $this->withFlash('warning', self::t('redirect_gone'), $page) : $page;
    }

    /**
     * What the customer sees of a redirect. PanelDNS also sends its own DNS targets, a check
     * value and the text of each check; those are for the reseller and stay here.
     */
    private static function redirectRow(array $r): array
    {
        $enabled = ($r['enabled'] ?? false) === true;
        $parked  = ($r['mode'] ?? '') === 'parked';
        $works   = is_array($r['status'] ?? null) && ($r['status']['ok'] ?? null) === true;
        return [
            'id'         => (int) ($r['id'] ?? 0),
            'host'       => (string) ($r['hostname'] ?? ''),
            'target'     => (string) ($r['target_url'] ?? ''),
            'parked'     => $parked,
            'code'       => (int) ($r['status_code'] ?? 301),
            'keep_path'  => !empty($r['keep_path']),
            'keep_query' => !empty($r['keep_query']),
            'enabled'    => $enabled,
            'state'      => self::t(!$enabled ? 'redirect_off' : ($works ? 'redirect_works' : 'redirect_not_yet')),
            'help'       => $enabled && !$works ? self::t('redirect_not_yet_help') : '',
        ];
    }

    /** FORM-KEEP-01: the redirect form as the customer sent it. */
    private static function postedRedirect(int $id): array
    {
        $text = static fn (string $key, int $max): string => mb_substr(mb_scrub(trim((string) self::typed($key)), 'UTF-8'), 0, $max);
        return [
            'id'         => $id,
            'name'       => $text('name', 253),
            'target'     => $text('target', 2048),
            'code'       => (int) ($_POST['code'] ?? 301),
            'keep_path'  => ($_POST['keep_path'] ?? '') === '1',
            'keep_query' => ($_POST['keep_query'] ?? '') === '1',
            'enabled'    => $id === 0 || ($_POST['enabled'] ?? '') === '1',
        ];
    }

    /**
     * REDIRECT-ZONE-01: the redirect, read again, when it is one of this zone; else null.
     * PanelDNS finds a redirect by its id in the whole account, so before every change its
     * own zone_id is compared here, whatever the form says.
     *
     * @return array{0:?array, 1:array} the redirect and the API answer
     */
    private function ownRedirect(int $zoneId, int $id): array
    {
        if ($id <= 0) return [null, ['status' => 404, 'error' => '']];
        $resp = $this->api->get("/api/v1/url-redirects/{$id}", ['zone_id' => $zoneId]);
        $r    = $resp['ok'] && is_array($resp['data']) ? $resp['data'] : null;
        return [$r !== null && (int) ($r['id'] ?? 0) === $id && self::isOfZone($r, $zoneId) ? $r : null, $resp];
    }

    /** Add a redirect ($id 0) or change one. */
    private function doRedirectSave(int $id): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $zone   = $zoneId > 0 ? $this->fetchOwnZone($zoneId) : null;
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());

        // A changed redirect without its id must not become a new one.
        if ($id <= 0 && isset($_POST['redirect_id'])) {
            return $this->withFlash('error', self::t('not_found'), $this->renderRedirects($zoneId));
        }
        $form = self::postedRedirect($id);
        $fail = fn (string $why): array => $this->withFlash('error', self::t('redirect_not_saved') . ' ' . $why, $this->renderRedirects($zoneId, $form));

        $old = null;
        if ($id > 0) {
            [$old, $resp] = $this->ownRedirect($zoneId, $id);
            if ($old === null) return $fail($resp['ok'] ?? false ? self::t('not_found') : $this->apiError($resp));
        }

        try {
            $host = $old !== null ? (string) ($old['hostname'] ?? '') : self::redirectHost($form['name'], (string) $zone['name']);
            $body = $old !== null && ($old['mode'] ?? '') === 'parked' ? [] : [
                'target_url'  => self::redirectTarget($form['target'], $host),
                'status_code' => in_array($form['code'], [301, 302, 307, 308], true) ? $form['code'] : 301,
                'keep_path'   => $form['keep_path'],
                'keep_query'  => $form['keep_query'],
            ];
        } catch (\InvalidArgumentException $e) {
            return $fail($e->getMessage());
        }

        if ($old !== null) {
            $resp = $this->api->customerWrite('PATCH', "/api/v1/url-redirects/{$id}", $body + ['enabled' => $form['enabled'], 'zone_id' => $zoneId]);
            if (!$resp['ok']) return $fail($this->redirectRefusal($resp));
        } else {
            $why = $this->redirectHostRefusal($host, (string) $zone['name'], $zoneId);
            if ($why !== null) return $fail($why);
            $resp = $this->api->customerWrite('POST', '/api/v1/url-redirects', $body + [
                'hostname' => $host, 'mode' => 'redirect', 'enabled' => true, 'manage_records' => true, 'zone_id' => $zoneId,
            ]);
            if (!$resp['ok']) return $fail($this->redirectRefusal($resp));
            if (!is_array($resp['data']) || !self::isOfZone($resp['data'], $zoneId)) {
                return $fail($this->undoMisplacedRedirect((array) $resp['data'], $host));
            }
        }

        $this->rotateCsrf();
        PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        $warnings = self::redirectWarnings($resp);
        if ($warnings !== []) {
            // They name DNS servers and records PanelDNS could not write: for staff.
            if (function_exists('logActivity')) {
                logActivity("PanelDNS: the web redirect {$host} of service #" . (int) ($this->params['serviceid'] ?? 0)
                    . ' was saved, with a warning: ' . substr(implode(' ', $warnings), 0, 300), (int) ($this->params['userid'] ?? 0));
            }
            $this->flash('warning', self::t('redirect_saved_partly'));
        } else {
            $this->flash('success', self::t($old !== null ? 'redirect_saved' : 'redirect_added', ['name' => $host]));
        }
        return $this->redirectTo('redirects', $zoneId);
    }

    private function renderRedirectDelete(): array
    {
        $zoneId = (int) ($_GET['zone'] ?? 0);
        $zone   = $zoneId > 0 ? $this->fetchOwnZone($zoneId) : null;
        if (!$zone) return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        [$redirect, $resp] = $this->ownRedirect($zoneId, (int) ($_GET['redirect'] ?? 0));
        if ($redirect === null) {
            return $this->withFlash('error', $resp['ok'] ?? false ? self::t('not_found') : $this->apiError($resp), $this->renderRedirects($zoneId));
        }
        return $this->page('redirect-delete', [
            'zone'     => $zone,
            'redirect' => self::redirectRow($redirect),
            'records'  => !empty($redirect['records_managed']),
        ]);
    }

    private function doRedirectDelete(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $id     = (int) ($_POST['redirect_id'] ?? 0);
        if (!$this->fetchOwnZone($zoneId)) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }
        [$redirect, $resp] = $this->ownRedirect($zoneId, $id);
        if ($redirect !== null) {
            // DELETE has no body, so zone_id goes in the address.
            $resp = $this->api->customerWrite('DELETE', "/api/v1/url-redirects/{$id}?zone_id={$zoneId}");
        }
        if ($redirect === null || !$resp['ok']) {
            $why = $redirect !== null ? $this->redirectRefusal($resp) : ($resp['ok'] ?? false ? self::t('not_found') : $this->apiError($resp));
            return $this->withFlash('error', self::t('redirect_not_deleted') . ' ' . $why, $this->renderRedirects($zoneId));
        }
        $this->rotateCsrf();
        PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        $this->flash('success', self::t('redirect_deleted', ['name' => (string) ($redirect['hostname'] ?? '')]));
        return $this->redirectTo('redirects', $zoneId);
    }

    /** The address a redirect is for: "" or @ is the domain itself. @throws \InvalidArgumentException */
    private static function redirectHost(string $name, string $zoneName): string
    {
        $name = rtrim(strtolower($name), '.');
        $zone = strtolower($zoneName);
        if ($zone === '') throw new \InvalidArgumentException(self::t('not_found'));
        $host = $name === '' || $name === '@' || $name === $zone ? $zone : (str_ends_with($name, '.' . $zone) ? $name : "{$name}.{$zone}");
        $sub  = $host === $zone ? [] : explode('.', substr($host, 0, -strlen($zone) - 1));
        foreach ($sub as $label) {
            if (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\z/', $label) !== 1) throw new \InvalidArgumentException(self::t('err_name'));
        }
        if (strlen($host) > 253 || count($sub) > self::MAX_LABELS_BELOW) throw new \InvalidArgumentException(self::t('err_name'));
        return $host;
    }

    /** Where it goes: a public web address. PanelDNS checks it again. @throws \InvalidArgumentException */
    private static function redirectTarget(string $url, string $host): string
    {
        if ($url === '') throw new \InvalidArgumentException(self::t('redirect_no_target'));
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url) !== 1) $url = 'https://' . $url;
        $parts = parse_url($url);
        $to    = is_array($parts) ? strtolower(rtrim((string) ($parts['host'] ?? ''), '.')) : '';
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1 || !str_contains($to, '.')
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException(self::t('redirect_bad_target'));
        }
        if ($to === strtolower($host)) throw new \InvalidArgumentException(self::t('redirect_loop'));
        return $url;
    }

    /**
     * REDIRECT-ZONE-01: may this address get a redirect here? Not when a part of the domain is
     * a zone of its own: www.shop.example.com belongs to shop.example.com, which another
     * customer of the reseller can hold. PanelDNS compares this too when it gets zone_id, but
     * an older one ignores that field and picks the zone from the address alone.
     */
    private function redirectHostRefusal(string $host, string $zoneName, int $zoneId): ?string
    {
        foreach ($this->zoneRedirects($zoneId)['rows'] as $r) {
            if (strtolower((string) ($r['hostname'] ?? '')) === $host) return self::t('redirect_exists', ['name' => $host]);
        }
        for ($name = $host; $name !== strtolower($zoneName); $name = substr($name, strpos($name, '.') + 1)) {
            $resp = $this->api->get('/api/v1/zones', ['name' => $name]);
            if (!$resp['ok'] || !is_array($resp['data'])) return self::t('check_failed');
            foreach ($resp['data'] as $z) {
                // An API without the filter answers with a list of other names.
                if (is_array($z) && strtolower((string) ($z['name'] ?? '')) === $name) return self::t('unavailable');
            }
        }
        return null;
    }

    /**
     * REDIRECT-ZONE-01: PanelDNS put the new redirect somewhere else. That takes a change
     * between the check and the create, on a PanelDNS that ignores zone_id. Take it back.
     */
    private function undoMisplacedRedirect(array $redirect, string $host): string
    {
        $id   = (int) ($redirect['id'] ?? 0);
        $gone = $id > 0 && $this->api->delete("/api/v1/url-redirects/{$id}")['ok'];
        if (function_exists('logActivity')) {
            logActivity("PanelDNS: the web redirect {$host} (#{$id}) was not made in the zone of service #" . (int) ($this->params['serviceid'] ?? 0)
                . ($gone ? ' and was deleted again.' : ' and could not be deleted. Check it in PanelDNS.'), (int) ($this->params['userid'] ?? 0));
        }
        return self::t('unavailable');
    }

    /** Why PanelDNS refused, in the customer's words. Its own text goes to the module log. */
    private function redirectRefusal(array $resp): string
    {
        $shown  = $this->apiError($resp);
        $status = (int) $resp['status'];
        return match (true) {
            PanelDnsResellerApi::reason($resp) === 'approval_required' => self::t('redirect_approval'),
            PanelDnsResellerApi::reason($resp) === 'hostname_not_in_zone' => self::t('unavailable'),
            $status === 422 => self::t('redirect_refused'),
            $status === 404 => self::t('redirect_none'),
            default => $shown,
        };
    }

    /** @return list<string> */
    private static function redirectWarnings(array $resp): array
    {
        $body = is_string($resp['raw_body'] ?? null) ? json_decode($resp['raw_body'], true) : null;
        $list = is_array($body) && is_array($body['warnings'] ?? null) ? $body['warnings'] : [];
        return array_values(array_filter($list, static fn ($w): bool => is_string($w) && $w !== ''));
    }

    // ── ZONE-INFO-01: certificates and lookups ───────────────────────────────

    /**
     * When the security certificates of this zone's websites end, those that need attention
     * first, at most five. [] when PanelDNS does not say, or the plan does not include it.
     *
     * @return list<array{bad:bool, text:string}>
     */
    private function certificates(array $zone): array
    {
        $zoneId = (int) $zone['id'];
        $rows   = $this->zoneInfo('certificates', $zoneId, function () use ($zoneId): array {
            $resp = $this->api->get("/api/v1/zones/{$zoneId}/expiry", ['kind' => 'certificate', 'per_page' => 100]);
            $none = $resp['ok'] && ($resp['meta']['certificates'] ?? null) !== true;
            $rows = [];
            foreach ($resp['ok'] && !$none && is_array($resp['data']) ? $resp['data'] : [] as $r) {
                if (!is_array($r) || ($r['kind'] ?? '') !== 'certificate' || (int) ($r['zone_id'] ?? 0) !== $zoneId) continue;
                $state = $r['status'] ?? '';
                if (!in_array($state, ['ok', 'mismatch'], true) || !is_int($r['days_left'] ?? null) || !is_string($r['expires_at'] ?? null)) continue;
                $rows[] = ['host' => (string) ($r['host'] ?? ''), 'mismatch' => $state === 'mismatch', 'at' => $r['expires_at']];
            }
            return [$resp, $none, $rows];
        });

        $out = [];
        foreach (is_array($rows) ? $rows : [] as $r) {
            $left = (strtotime($r['at']) ?: 0) - time();
            $date = PanelDnsResellerText::date($r['at']);
            $key  = match (true) {
                $left < 0          => 'cert_ended',
                $r['mismatch']     => 'cert_mismatch',
                $left < 30 * 86400 => 'cert_ends',
                default            => 'cert_ok',
            };
            $out[] = ['bad' => $key !== 'cert_ok', 'left' => $left, 'text' => self::t($key, ['name' => $r['host'], 'date' => $date]),
                'short' => match ($key) {
                    'cert_ended'    => self::t('cert_ended_short', ['date' => PanelDnsResellerText::date($r['at'], true, false)]),
                    'cert_mismatch' => self::t('cert_mismatch_short'),
                    'cert_ends'     => self::t('cert_ends_short', ['date' => PanelDnsResellerText::date($r['at'], true, false)]),
                    default         => '',
                }];
        }
        usort($out, static fn (array $a, array $b): int => [$b['bad'], $a['left']] <=> [$a['bad'], $b['left']]);
        return array_slice($out, 0, 5);
    }

    /** "DNS lookups in the last 24 hours: 1,234", or '' when PanelDNS does not count them. */
    private function lookups(int $zoneId): string
    {
        $n = $this->zoneInfo('lookups', $zoneId, function () use ($zoneId): array {
            $resp = $this->api->get("/api/v1/zones/{$zoneId}/query-logs/summary", ['hours' => 24]);
            $n    = $resp['ok'] ? ($resp['data']['per_minute']['totals']['queries'] ?? null) : null;
            return [$resp, false, is_int($n) && $n >= 0 ? $n : null]; // no number is not 0
        });
        return is_int($n) ? self::t('lookups_day', ['count' => PanelDnsResellerLang::number($n)]) : '';
    }

    /**
     * One fact about a zone, remembered. A 404, or $none, means this plan does not have it, so
     * other zones are not asked either. Any other failure is remembered for a minute, so a
     * slow PanelDNS is not asked again on each click.
     *
     * @param \Closure(): array{0:array, 1:bool, 2:mixed} $read the answer, "not in this plan", the fact
     */
    private function zoneInfo(string $what, int $zoneId, \Closure $read): mixed
    {
        if (self::cached($this->offerKey($what)) === 0) return null;
        $key = "paneldns-zone-{$what}:{$zoneId}";
        $hit = self::cached($key);
        if (is_array($hit) && array_key_exists('v', $hit)) return $hit['v'];

        [$resp, $none, $value] = $read();
        if ($none || (int) ($resp['status'] ?? 0) === 404) {
            $this->rememberOffer($what, false);
            return null;
        }
        self::cache($key, ['v' => $value], $resp['ok'] || (int) $resp['status'] === 403 ? self::TTL_ZONE_INFO : 60);
        return $value;
    }

    // ── ZONE-LINK-01: this domain in the DNS control panel ───────────────────

    /**
     * A sign-in link that opens this domain. The zone was just checked to be this customer's;
     * PanelDNS checks it against the sub-client again. The link works once, for a minute, so
     * it is made when it is clicked and used exactly as it came.
     *
     * PANEL-FIRST-01 (v1.11.0): the link on WHMCS's own domain page has the domain's name
     * (dnsdomain) instead of the zone.
     */
    private function openPortal(): array
    {
        if (!isset($_GET['zone']) && isset($_GET['dnsdomain'])) return $this->renderDomain(true);

        $zoneId = (int) ($_GET['zone'] ?? 0);
        if ($zoneId <= 0 || !$this->fetchOwnZone($zoneId)) {
            return $this->withFlash('error', self::t('not_found'), $this->renderZonesList());
        }
        return $this->signInToZone($zoneId);
    }

    /** The sign-in itself. $zoneId was just checked to be this customer's. */
    private function signInToZone(int $zoneId): array
    {
        $resp = $this->api->mintSubClientSsoToken($this->subClientId, $zoneId);
        $url  = $resp['ok'] && is_array($resp['data']) ? (string) ($resp['data']['login_url'] ?? '') : '';
        if ($url === '') {
            $this->apiError($resp); // the reason, for the module log
            return $this->withFlash('error', self::t('login_failed') . ' ' . self::t('login_failed_here'), $this->renderRecords($zoneId));
        }
        return $this->page('sso-redirect', ['redirect_url' => $url]);
    }
}
