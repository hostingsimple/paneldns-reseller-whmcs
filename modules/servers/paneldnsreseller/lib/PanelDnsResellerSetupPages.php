<?php

/**
 * The pages that move a domain here (v1.10.0), used by PanelDnsEmbeddedDnsManager:
 *
 *   SCAN-01         copy the records the domain has today
 *   EMAIL-SETUP-01  the records for Google Workspace or Microsoft 365
 *   NS-CHANGE-01    the domain's nameservers: change them, and see whether it points here
 *
 * Each page shows what would happen first. A change is a POST with the DNS pages' security
 * code, works everything out again, and never trusts what the form says about a record, a
 * domain or a nameserver.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

trait PanelDnsResellerSetupPages
{
    // ── Copy existing records (SCAN-01) ──────────────────────────────────────

    /** Seconds a list of found records can be used after the lookup. */
    private static int $scanKept = 1800;

    /** Seconds before the same domain is looked up again; and for "points here". */
    private static int $lookupPause = 60;

    /** A copy stops after this many seconds; the rest stays in the list for the next press. */
    private static float $copySeconds = 20.0;

    /** @return list<array>|null the zone's records, or null when they could not be read */
    private function zoneRecords(int $zoneId): ?array
    {
        $resp = $this->api->getAllPages("/api/v1/zones/{$zoneId}/records", ['per_page' => self::RECORDS_PER_PAGE], self::RECORDS_MAX_PAGES);
        return $resp['ok'] ? array_values(array_filter($resp['data'], 'is_array')) : null;
    }

    private function scanKey(int $zoneId): string
    {
        return 'paneldns_scan_' . (int) $this->params['serviceid'] . '_' . $zoneId;
    }

    /** What the last lookup of this domain found, while it can still be used. */
    private function lastScan(int $zoneId): ?array
    {
        $this->ensureSession();
        $scan = $_SESSION[$this->scanKey($zoneId)] ?? null;
        return is_array($scan) && (int) ($scan['at'] ?? 0) > time() - self::$scanKept ? $scan : null;
    }

    private static function rowId(array $row): string
    {
        return substr(sha1((string) json_encode([$row['name'], $row['type'], $row['content'], $row['priority']])), 0, 16);
    }

    /**
     * What to do with one found record, given the records the domain has here.
     *
     * @return array{state:string, why:string} state: new | differs (not ticked) | have | no
     */
    private static function rowState(array $row, array $records, string $zoneName): array
    {
        $isSpf   = PanelDnsResellerRecord::isSpf($row['type'], $row['content']);
        $isDmarc = PanelDnsResellerRecord::isDmarc($row['type'], $row['content']);
        $state   = ['state' => 'new', 'why' => ''];
        foreach ($records as $r) {
            if (PanelDnsResellerRecord::relativeName((string) ($r['name'] ?? ''), $zoneName) !== $row['name']) continue;
            $type    = strtoupper((string) ($r['type'] ?? ''));
            $content = (string) ($r['content'] ?? '');
            if ($type === $row['type'] && PanelDnsResellerRecord::comparable($type, $content) === PanelDnsResellerRecord::comparable($type, $row['content'])) {
                return ['state' => 'have', 'why' => 'Already here.'];
            }
            if ($type === 'CNAME' || $row['type'] === 'CNAME') {
                $state = ['state' => 'no', 'why' => "This name has another record here ({$type} {$content}). Delete that one first if you want this one."];
            } elseif ($isSpf && PanelDnsResellerRecord::isSpf($type, $content)) {
                $state = ['state' => 'no', 'why' => 'There is an SPF record here already, and only one is allowed.'];
            } elseif ($isDmarc && PanelDnsResellerRecord::isDmarc($type, $content)) {
                $state = ['state' => 'no', 'why' => 'There is a DMARC record here already, and only one is allowed.'];
            } elseif ($state['state'] === 'new' && $type === $row['type'] && in_array($type, ['A', 'AAAA', 'MX', 'ALIAS'], true)) {
                $state = ['state' => 'differs', 'why' => "Here it is {$content} now. Tick this only if you want both."];
            } elseif ($state['state'] === 'new' && $type === 'ALIAS' && in_array($row['type'], ['A', 'AAAA'], true)) {
                $state = ['state' => 'no', 'why' => 'This name has an ALIAS record here. Delete that one first if you want this one.'];
            }
        }
        if ($state['state'] === 'no') return $state;
        try {
            PanelDnsResellerRecord::payload($row);
        } catch (\InvalidArgumentException $e) {
            return ['state' => 'no', 'why' => 'This one cannot be copied. ' . $e->getMessage()];
        }
        return $state;
    }

    private function renderScan(?int $zoneId = null): array
    {
        $zoneId ??= (int) ($_GET['zone'] ?? 0);
        $zone = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $scan = $this->lastScan($zoneId);
        $rows = [];
        $ready = 0;
        if ($scan !== null) {
            $records = $this->zoneRecords($zoneId);
            if ($records === null) {
                return $this->withFlash('error', PanelDnsResellerService::MSG_LOAD_FAILED, $this->renderRecords($zoneId));
            }
            $name = (string) ($zone['name'] ?? '');
            foreach ($scan['rows'] as $row) {
                $state = self::rowState($row, $records, $name);
                if (in_array($state['state'], ['new', 'differs'], true)) $ready++;
                $rows[] = ['id' => self::rowId($row), 'host' => $row['name'] === '@' ? $name : $row['name'] . '.' . $name] + $row + $state;
            }
        }
        return $this->page('zone-scan', [
            'zone'      => $zone,
            'zone_live' => PanelDnsResellerHooks::zoneIsLive(['data' => $zone]),
            'can_look'  => PanelDnsResellerLookup::available(),
            'scanned'   => $scan !== null,
            'complete'  => (bool) ($scan['complete'] ?? false),
            'answered'  => (bool) ($scan['answered'] ?? false),
            'rows'      => $rows,
            'ready'     => $ready,
        ]);
    }

    /** Look the domain up. Up to PanelDnsResellerLookup::SECONDS; the page says so. */
    private function doScan(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $zone   = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $key  = 'paneldns-scan:' . $this->api->identityHash() . ':' . $zoneId;
        $scan = self::cached($key);
        if (!is_array($scan)) {
            $scan = PanelDnsResellerLookup::scan((string) ($zone['name'] ?? '')) + ['at' => time()];
            self::cache($key, $scan, self::$lookupPause);
        }
        $this->ensureSession();
        $_SESSION[$this->scanKey($zoneId)] = $scan;
        $this->rotateCsrf();
        return $this->redirectTo('scan', $zoneId);
    }

    /**
     * Add the ticked records. The form sends only their ids: the records themselves come
     * from the lookup kept in the session, so a form cannot bring in records of its own.
     * Each one is still checked like a typed record, against the domain's live records.
     */
    private function doScanAdd(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $zone   = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $scan  = $this->lastScan($zoneId);
        $known = [];
        foreach ($scan['rows'] ?? [] as $row) $known[self::rowId($row)] = $row;
        $pick = array_values(array_unique(array_map(static fn ($v) => is_string($v) ? $v : '', is_array($_POST['pick'] ?? null) ? $_POST['pick'] : [])));
        if ($scan === null || array_diff($pick, array_keys($known)) !== []) {
            return $this->withFlash('warning', 'This list is out of date. Look the records up again. Nothing was added.', $this->renderScan($zoneId));
        }
        if ($pick === []) {
            return $this->withFlash('error', 'Tick the records you want to add.', $this->renderScan($zoneId));
        }
        $records = $this->zoneRecords($zoneId);
        if ($records === null) {
            return $this->withFlash('error', 'Nothing was added. ' . self::MSG_SERVER_ERROR, $this->renderScan($zoneId));
        }

        $name    = (string) ($zone['name'] ?? '');
        $end     = microtime(true) + self::$copySeconds;
        $added   = $waiting = $left = 0;
        $refused = [];
        foreach ($pick as $i => $id) {
            if (microtime(true) >= $end) {
                $left = count($pick) - $i;
                break;
            }
            $row   = $known[$id];
            $label = $row['type'] . ' ' . ($row['name'] === '@' ? $name : $row['name']);
            $state = self::rowState($row, $records, $name);
            if ($state['state'] === 'have') continue;
            if ($state['state'] === 'no') {
                $refused[] = $label . ': ' . $state['why'];
                continue;
            }
            $resp = $this->api->post("/api/v1/zones/{$zoneId}/records", PanelDnsResellerRecord::payload($row));
            if ($resp['ok']) {
                (int) $resp['status'] === 202 ? $waiting++ : $added++;
                $records[] = $row; // so a second SPF in the same list is refused too
                continue;
            }
            $refused[] = $label . ': ' . $this->apiError($resp);
            if (in_array((int) $resp['status'], [0, 401, 403, 429], true) || (int) $resp['status'] >= 500) {
                $left = count($pick) - $i - 1; // the rest would fail the same way
                break;
            }
        }

        if ($added + $waiting > 0) {
            $this->rotateCsrf();
            PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        }
        $done = ($added === 1 ? '1 record was added.' : $added . ' records were added.')
            . ($waiting > 0 ? ' ' . $waiting . ' sent for approval.' : '');
        if ($refused !== [] || $left > 0) {
            $msg = $done . ($left > 0 ? ' ' . $left . ' not tried yet.' : '')
                . ($refused !== [] ? ' Not added: ' . implode(' ', array_slice($refused, 0, 3)) . (count($refused) > 3 ? ' And ' . (count($refused) - 3) . ' more.' : '') : '');
            return $this->withFlash($added + $waiting > 0 ? 'warning' : 'error', $msg, $this->renderScan($zoneId));
        }
        if ($waiting > 0) {
            $this->flash('info', $done . ' They appear here once they have been approved.');
        } else {
            $this->flash('success', $done . ' Check the list. When it is complete, change the nameservers.');
        }
        return $this->redirectTo('records', $zoneId);
    }

    // ── Email setup (EMAIL-SETUP-01) ─────────────────────────────────────────

    /** @return array{mail?:string, mx?:string} the choice in a form that was sent */
    private static function postedEmail(): array
    {
        return array_filter(['mail' => self::typed('mail'), 'mx' => self::typed('mx')], 'is_string');
    }

    /** @param array{mail?:string, mx?:string}|null $in null = the address */
    private function renderEmail(?int $zoneId = null, ?array $in = null): array
    {
        $zoneId ??= (int) ($_GET['zone'] ?? 0);
        $zone = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $in   ??= array_filter(['mail' => $_GET['dnsmail'] ?? null, 'mx' => $_GET['dnsmx'] ?? null], 'is_string');
        $mail   = isset(PanelDnsResellerEmailSetup::SERVICES[$in['mail'] ?? '']) ? $in['mail'] : '';
        $typed  = mb_substr(mb_scrub(trim($in['mx'] ?? ''), 'UTF-8'), 0, 253);
        $host   = $mail === 'microsoft' ? PanelDnsResellerEmailSetup::microsoftHost($typed) : null;
        $plan   = null;
        $error  = null;
        if ($mail === 'google' || $host !== null) {
            $records = $this->zoneRecords($zoneId);
            if ($records === null) {
                $error = PanelDnsResellerService::MSG_LOAD_FAILED;
            } else {
                $plan = PanelDnsResellerEmailSetup::plan($mail, (string) $host, $records, (string) ($zone['name'] ?? ''));
            }
        } elseif ($mail === 'microsoft' && $typed !== '') {
            $error = 'That is not a Microsoft 365 mail server name. It ends in mail.protection.outlook.com or mx.microsoft.';
        }
        return $this->page('email-setup', [
            'zone'     => $zone,
            'mail_services' => array_map(static fn (array $s) => $s['label'], PanelDnsResellerEmailSetup::SERVICES),
            'mail'     => $mail,
            'label'    => PanelDnsResellerEmailSetup::SERVICES[$mail]['label'] ?? '',
            'mx'       => $typed,
            'plan'     => $plan,
            'error'    => $error,
        ]);
    }

    private function doEmail(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $zone   = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $in   = self::postedEmail();
        $mail = $in['mail'] ?? '';
        $host = $mail === 'microsoft' ? PanelDnsResellerEmailSetup::microsoftHost($in['mx'] ?? '') : '';
        if (!isset(PanelDnsResellerEmailSetup::SERVICES[$mail]) || $host === null) return $this->renderEmail($zoneId, $in);

        $records = $this->zoneRecords($zoneId);
        if ($records === null) return $this->withFlash('error', 'Nothing was changed. ' . self::MSG_SERVER_ERROR, $this->renderEmail($zoneId, $in));
        $plan = PanelDnsResellerEmailSetup::plan($mail, $host, $records, (string) ($zone['name'] ?? ''));

        if ($plan['changes'] === []) return $this->renderEmail($zoneId, $in);
        // Only what was shown: the records may have changed since.
        if (!hash_equals($plan['hash'], (string) self::typed('plan'))) {
            return $this->withFlash('warning', 'Your records have changed since this page was opened. Look at the list again. Nothing was changed.', $this->renderEmail($zoneId, $in));
        }
        if ($plan['replaces'] && (string) ($_POST['replace_ok'] ?? '') !== '1') {
            return $this->withFlash('error', 'Tick the box to confirm that the old records may be deleted. Nothing was changed.', $this->renderEmail($zoneId, $in));
        }

        $done = $waiting = 0;
        foreach ($plan['changes'] as $c) {
            $path = "/api/v1/zones/{$zoneId}/records";
            $resp = match ($c['do']) {
                'add'    => $this->api->post($path, PanelDnsResellerRecord::payload($c)),
                'change' => $this->api->patch("{$path}/{$c['id']}", ['content' => $c['content']]),
                'delete' => $this->api->delete("{$path}/{$c['id']}"),
            };
            if (!$resp['ok']) {
                if ($done + $waiting > 0) $this->rotateCsrf();
                return $this->withFlash($done + $waiting > 0 ? 'warning' : 'error',
                    ($done + $waiting > 0 ? 'Only a part was changed. The list below shows what is left. ' : 'Nothing was changed. ') . $this->apiError($resp),
                    $this->renderEmail($zoneId, $in));
            }
            (int) $resp['status'] === 202 ? $waiting++ : $done++;
        }
        $this->rotateCsrf();
        PanelDnsResellerService::forgetSubClientSummary($this->subClientId);
        if ($waiting > 0) {
            $this->flash('info', 'Sent for approval. Your change appears here once it has been approved.');
        } else {
            $this->flash('success', 'The records for ' . PanelDnsResellerEmailSetup::SERVICES[$mail]['label'] . ' are set. ' . self::MSG_SPREAD);
        }
        return $this->redirectTo('records', $zoneId);
    }

    // ── Nameservers (NS-CHANGE-01) ───────────────────────────────────────────

    /** @return string[] valid host names, lower-cased, at most the five WHMCS can store */
    private static function hostNames(array $list): array
    {
        $out = [];
        foreach ($list as $ns) {
            $ns = is_scalar($ns) ? strtolower(rtrim(trim((string) $ns), '.')) : '';
            if (str_contains($ns, '.') && self::validName($ns)) $out[] = $ns;
        }
        return array_slice(array_values(array_unique($out)), 0, 5);
    }

    private static function sameNames(array $a, array $b): bool
    {
        sort($a);
        sort($b);
        return $a === $b;
    }

    /**
     * Whether this user may change this domain's nameservers here, and from what to what.
     *
     * Only for a domain that is Active on this client's own WHMCS account (never by the
     * "any name" product setting), whose zone is live, and only to the nameservers PanelDNS
     * gives for that zone. The user needs the domain permission. Anything that cannot be
     * checked is a no; the page then only shows what to enter by hand.
     *
     * DomainGetNameservers: https://developers.whmcs.com/api-reference/domaingetnameservers/
     *
     * @return array{ok:bool, why:string, domain_id:int, old:string[], new:string[]}
     */
    private function nameserverPlan(array $zone, bool $fresh = false): array
    {
        $new = self::hostNames(is_array($zone['nameservers'] ?? null) ? $zone['nameservers'] : []);
        $no  = static fn (string $why): array => ['ok' => false, 'why' => $why, 'domain_id' => 0, 'old' => [], 'new' => $new];

        if (strtolower((string) ($zone['status'] ?? '')) !== 'active' || !PanelDnsResellerHooks::zoneIsLive(['data' => $zone])) {
            return $no('This domain is not live here yet. Do not change its nameservers until it is.');
        }
        if (empty($zone['provider_id'])) { // not said by an older PanelDNS: then it is a no
            return $no('We cannot change the nameservers of this domain on this page.');
        }
        if (count($new) < 2) {
            return $no('We could not read the nameservers for this domain. Please contact support.');
        }
        if (!PanelDnsResellerService::userMayChangeNameservers($this->params)) {
            return $no('Your user account may not change domains. Ask the account owner, or change the nameservers where the domain was bought.');
        }
        try {
            $domainId = PanelDnsResellerHooks::clientDomainId((int) ($this->params['userid'] ?? 0), (string) ($zone['name'] ?? ''));
        } catch (\Throwable $e) {
            return $no(self::MSG_CHECK_FAILED);
        }
        if ($domainId === null) {
            return $no('This domain was not bought here, so we cannot change its nameservers for you.');
        }

        $key = 'paneldns-domain-ns:' . $domainId;
        $old = $fresh ? null : self::cached($key);
        if (!is_array($old)) {
            $resp = $this->localApi('DomainGetNameservers', ['domainid' => $domainId]);
            $old  = ($resp['result'] ?? '') === 'success'
                ? self::hostNames([$resp['ns1'] ?? '', $resp['ns2'] ?? '', $resp['ns3'] ?? '', $resp['ns4'] ?? '', $resp['ns5'] ?? '']) : [];
            if ($old !== []) self::cache($key, $old, self::$lookupPause);
        }
        if ($old === []) {
            return $no('We could not read the current nameservers of this domain, so you cannot change them on this page.');
        }
        return ['ok' => true, 'why' => '', 'domain_id' => $domainId, 'old' => $old, 'new' => $new];
    }

    private static function planHash(array $plan): string
    {
        return sha1((string) json_encode([$plan['domain_id'], $plan['old'], $plan['new']]));
    }

    private function renderNameservers(?int $zoneId = null): array
    {
        $zoneId ??= (int) ($_GET['zone'] ?? 0);
        $zone = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $plan    = $this->nameserverPlan($zone);
        $records = $this->zoneRecords($zoneId);
        // Changing over to a domain without records takes the website and email down.
        $useful  = $records === null ? [] : array_filter($records, static fn (array $r) => !in_array(strtoupper((string) ($r['type'] ?? '')), ['NS', 'SOA'], true));
        return $this->page('nameservers', [
            'zone'      => $zone,
            'zone_live' => PanelDnsResellerHooks::zoneIsLive(['data' => $zone]),
            'new_ns'    => $plan['new'] !== [] ? $plan['new'] : PanelDnsResellerService::zoneNameservers($this->api, $this->params, $zone),
            'old_ns'    => $plan['old'],
            'can'       => $plan['ok'],
            'why'       => $plan['why'],
            'is_set'    => $plan['ok'] && self::sameNames($plan['old'], $plan['new']),
            'plan'      => self::planHash($plan),
            'is_empty'  => $records !== null && $useful === [],
            'can_look'  => PanelDnsResellerLookup::available(),
            'check'     => $this->cachedCheck($zone),
        ]);
    }

    /**
     * Change the nameservers with WHMCS's own API, which asks the registrar:
     * https://developers.whmcs.com/api-reference/domainupdatenameservers/
     */
    private function doNameservers(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $zone   = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $plan = $this->nameserverPlan($zone, true);
        if (!$plan['ok']) return $this->withFlash('error', 'Nothing was changed. ' . $plan['why'], $this->renderNameservers($zoneId));
        if (self::sameNames($plan['old'], $plan['new'])) return $this->renderNameservers($zoneId);
        if (!hash_equals(self::planHash($plan), (string) self::typed('plan'))) {
            return $this->withFlash('warning', 'The nameservers have changed since this page was opened. Look at them again. Nothing was changed.', $this->renderNameservers($zoneId));
        }
        if ((string) ($_POST['ds_ok'] ?? '') !== '1') {
            return $this->withFlash('error', 'Check DNSSEC first, then tick the box. Nothing was changed.', $this->renderNameservers($zoneId));
        }

        $vars = ['domainid' => $plan['domain_id']];
        foreach ($plan['new'] as $i => $ns) $vars['ns' . ($i + 1)] = $ns;
        $resp = $this->localApi('DomainUpdateNameservers', $vars);
        $ok   = ($resp['result'] ?? '') === 'success';
        self::cache('paneldns-domain-ns:' . $plan['domain_id'], null, 1);
        self::cache($this->checkKey($zone), null, 1);
        if (function_exists('logActivity')) {
            logActivity('PanelDNS: nameservers of ' . (string) $zone['name'] . ' (domain #' . $plan['domain_id'] . ') '
                . ($ok ? 'changed' : 'NOT changed, the registrar module answered "' . substr((string) ($resp['message'] ?? $resp['error'] ?? 'nothing'), 0, 200) . '":')
                . ' from ' . implode(', ', $plan['old']) . ' to ' . implode(', ', $plan['new'])
                . ' by the customer, service #' . (int) $this->params['serviceid'], (int) ($this->params['userid'] ?? 0));
        }
        if (!$ok) {
            return $this->withFlash('error', 'The nameservers were not changed. The domain may be locked, or its registry did not answer. Try again later, or contact support.',
                $this->renderNameservers($zoneId));
        }
        $this->rotateCsrf();
        $this->flash('success', 'The nameservers were changed. It can take up to 48 hours before everyone sees it. Leave your old DNS running until then.');
        return $this->redirectTo('nameservers', $zoneId);
    }

    /** @return array the answer; [] when the call could not be made */
    private function localApi(string $command, array $vars): array
    {
        try {
            $resp = function_exists('localAPI') ? localAPI($command, $vars) : null;
        } catch (\Throwable $e) {
            $resp = ['result' => 'error', 'message' => get_class($e)];
        }
        if (function_exists('logModuleCall') && (!is_array($resp) || ($resp['result'] ?? '') !== 'success')) {
            logModuleCall('paneldnsreseller', 'localapi:' . $command, $vars, is_array($resp) ? substr((string) json_encode($resp), 0, 1000) : 'no answer', '');
        }
        return is_array($resp) ? $resp : [];
    }

    /** "Does my domain point here?": one short lookup, only when asked, kept for a while. */
    private function doNameserverCheck(): array
    {
        $zoneId = (int) ($_POST['zone_id'] ?? 0);
        $zone   = $this->fetchOwnZone($zoneId);
        if (!$zone) return $this->withFlash('error', self::MSG_NOT_FOUND, $this->renderZonesList());

        $key = $this->checkKey($zone);
        $hit = self::cached($key);
        if (!is_array($hit) || (int) ($hit['at'] ?? 0) < time() - self::$lookupPause) {
            $new   = self::hostNames(PanelDnsResellerService::zoneNameservers($this->api, $this->params, $zone));
            $seen  = PanelDnsResellerLookup::nameservers((string) ($zone['name'] ?? ''));
            $ours  = $seen === null ? [] : array_intersect($seen, $new);
            $state = match (true) {
                $seen === null || $new === []   => 'unknown',
                $ours === []                    => 'elsewhere',
                count($ours) === count($seen)   => 'here',
                default                         => 'partly',
            };
            self::cache($key, ['state' => $state, 'seen' => $seen ?? [], 'at' => time()], $state === 'here' ? 3600 : 300);
        }
        $this->rotateCsrf();
        return $this->redirectTo('nameservers', $zoneId);
    }

    private function checkKey(array $zone): string
    {
        return 'paneldns-ns-check:' . $this->api->identityHash() . ':' . (int) ($zone['id'] ?? 0);
    }

    /** The last check, never a new one: a page never waits for DNS. */
    private function cachedCheck(array $zone): ?array
    {
        $hit = self::cached($this->checkKey($zone));
        if (!is_array($hit) || !isset($hit['state'])) return null;
        return ['state' => $hit['state'], 'seen' => (array) $hit['seen'], 'when' => PanelDnsResellerText::date(gmdate('Y-m-d\TH:i:s\Z', (int) $hit['at']))];
    }

    // ── WHMCS's cache, never fatal ───────────────────────────────────────────

    private static function cached(string $key): mixed
    {
        try {
            return class_exists('\WHMCS\Cache\Store') ? (new \WHMCS\Cache\Store())->get($key) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function cache(string $key, mixed $value, int $seconds): void
    {
        try {
            if (class_exists('\WHMCS\Cache\Store')) (new \WHMCS\Cache\Store())->put($key, $value, $seconds);
        } catch (\Throwable $e) { /* only a shortcut */ }
    }
}
