<?php

/**
 * STAFF-VIEW-01 (v1.10.0): the domains and records of one service, for staff on the service
 * page in the WHMCS admin area. To read only: nothing here can change a record, and each
 * domain has a link to the PanelDNS dashboard, where staff sign in themselves.
 *
 * Loaded on demand. WHMCS calls AdminServicesTabFields for every view of a service page, and
 * documents no hook to load a part of it later
 * (https://developers.whmcs.com/provisioning-modules/admin-services-tab/), so a link opens
 * the same page with one more parameter, and only then is PanelDNS asked. WHMCS has checked
 * by then that this admin may see the service.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

final class PanelDnsResellerStaffView
{
    /** Records on one page; PanelDNS takes 1 to 500. */
    const RECORDS_SHOWN = 100;

    /** PanelDNS lists 50 zones a page, whatever is asked. */
    const ZONES_SHOWN = 50;

    /**
     * @param array $params      WHMCS module parameters of the service
     * @param int   $subClientId from the service's Dedicated IP
     * @param array $query       the page's address ($_GET)
     * @param string $dashboard  '' or the address of PanelDNS, without a slash at the end
     * @return string HTML, with every value escaped
     */
    public static function html(PanelDnsResellerApi $api, array $params, int $subClientId, array $query, string $dashboard): string
    {
        $page = 'clientsservices.php?userid=' . (int) ($params['userid'] ?? 0) . '&id=' . (int) ($params['serviceid'] ?? 0);
        if (!isset($query['paneldnsview'])) {
            return '<p>' . self::button($page . '&paneldnsview=1', 'list', 'Show domains and records') . '</p>';
        }
        $zoneId = PanelDnsResellerHooks::parseId($query['paneldnszone'] ?? null);
        $no     = max(1, min(1000, (int) (is_scalar($query['paneldnspage'] ?? null) ? $query['paneldnspage'] : 1)));
        $html   = $zoneId !== null
            ? self::records($api, $page, $subClientId, $zoneId, $no, $dashboard)
            : self::zones($api, $page, $subClientId, $no, $dashboard);
        return $html . '<p style="margin:14px 0 0">' . self::button($page, 'cross', 'Hide') . '</p>';
    }

    private static function zones(PanelDnsResellerApi $api, string $page, int $subClientId, int $no, string $dashboard): string
    {
        $resp = $api->get('/api/v1/zones', ['sub_client_id' => $subClientId, 'page' => $no]);
        if (!$resp['ok'] || !is_array($resp['data'])) return self::failed($resp);

        $rows = [];
        foreach ($resp['data'] as $z) {
            // The list is asked for one customer; a row of anyone else is never shown.
            if (!is_array($z) || PanelDnsResellerHooks::parseId($z['sub_client_id'] ?? null) !== $subClientId) continue;
            $id     = (int) ($z['id'] ?? 0);
            $rows[] = [
                self::link("{$page}&paneldnsview=1&paneldnszone={$id}", (string) ($z['name'] ?? '')),
                self::pill((string) ($z['status'] ?? '')),
                $dashboard !== '' ? self::button("{$dashboard}/zones/{$id}", 'out', 'Open in PanelDNS', true) : '',
            ];
        }
        if ($rows === [] && $no === 1) return self::none('globe', 'No domains yet.');
        return self::table(['Domain', 'Status', 'PanelDNS'], $rows)
            . self::pages("{$page}&paneldnsview=1", $no, (int) ($resp['meta']['total'] ?? 0), self::ZONES_SHOWN);
    }

    private static function records(PanelDnsResellerApi $api, string $page, int $subClientId, int $zoneId, int $no, string $dashboard): string
    {
        $back = '<p>' . self::button($page . '&paneldnsview=1', 'list', 'All domains') . '</p>';
        $resp = $api->get("/api/v1/zones/{$zoneId}");
        if (!$resp['ok'] || !is_array($resp['data'])) return $back . self::failed($resp);
        $zone = $resp['data'];
        // The number comes from the address: only a zone of this service's customer.
        if ((int) ($zone['id'] ?? 0) !== $zoneId || PanelDnsResellerHooks::parseId($zone['sub_client_id'] ?? null) !== $subClientId) {
            return $back . '<div class="alert alert-danger">That domain does not belong to this service.</div>';
        }

        $resp = $api->get("/api/v1/zones/{$zoneId}/records", ['page' => $no, 'per_page' => self::RECORDS_SHOWN]);
        $head = '<div class="dnsm-two" style="margin-bottom:12px"><strong style="font-size:17px">' . self::text($zone['name'] ?? '') . '</strong>'
            . ($dashboard !== '' ? self::button("{$dashboard}/zones/{$zoneId}", 'out', 'Open in PanelDNS', true) : '') . '</div>';
        if (!$resp['ok'] || !is_array($resp['data'])) return $back . $head . self::failed($resp);

        $rows = [];
        foreach ($resp['data'] as $r) {
            if (!is_array($r)) continue;
            $type   = strtoupper((string) ($r['type'] ?? ''));
            $value  = (in_array($type, PanelDnsResellerText::PRIORITY_TYPES, true) ? (string) ($r['priority'] ?? '') . ' ' : '') . (string) ($r['content'] ?? '');
            $rows[] = [
                '<span class="dnsm-type" data-t="' . self::text($type) . '">' . self::text($type) . '</span>',
                '<span class="dnsm-mono dnsm-host">' . self::text($r['name'] ?? '') . '</span>',
                '<div class="dnsm-to"><span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span><span class="dnsm-mono">' . self::text(ltrim($value)) . '</span></div>',
                self::text($r['ttl'] ?? ''),
            ];
        }
        return $back . $head . ($rows === [] && $no === 1 ? self::none('list', 'No records yet.') : self::table(['Type', 'Name', 'Value', 'TTL'], $rows))
            . self::pages("{$page}&paneldnsview=1&paneldnszone={$zoneId}", $no, (int) ($resp['meta']['total'] ?? 0), self::RECORDS_SHOWN);
    }

    private static function failed(array $resp): string
    {
        return '<div class="alert alert-danger">' . self::text(match ((int) ($resp['status'] ?? 0)) {
            404      => 'PanelDNS does not have that domain any more.',
            429      => 'PanelDNS is busy. Open this again in a minute.',
            401, 403 => 'PanelDNS refused the API token. It needs the scopes zones:read and records:read.',
            default  => 'PanelDNS did not answer. The module log has the details.',
        }) . '</div>';
    }

    /** @param list<string> $head @param list<list<string>> $rows cells that are HTML already */
    private static function table(array $head, array $rows): string
    {
        $html = '<table class="table' . ($head[0] === 'Type' ? ' dnsm-rec' : '') . '" role="table"><thead role="rowgroup"><tr role="row">';
        foreach ($head as $h) $html .= '<th role="columnheader" scope="col">' . self::text($h) . '</th>';
        $html .= '</tr></thead><tbody role="rowgroup">';
        foreach ($rows as $row) {
            $html .= '<tr role="row">';
            foreach ($row as $i => $cell) $html .= '<td role="cell" class="dnsm-c' . ($head[0] === 'Type' ? $i + 1 : 0) . '" data-label="' . self::text($head[$i]) . '"' . ($i < 3 ? ' data-plain' : '') . '>' . $cell . '</td>';
            $html .= '</tr>';
        }
        return $html . '</tbody></table>';
    }

    private static function none(string $icon, string $text): string
    {
        return '<div class="dnsm-empty"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-' . $icon . '"></span></span><p>' . $text . '</p></div>';
    }

    private static function pill(string $status): string
    {
        $tone = match (strtolower($status)) { 'active' => 'ok', 'provisioning', 'pending', 'suspended' => 'warn', 'deleted' => 'mute', default => 'bad' };
        return $status === '' ? '' : '<span class="dnsm-pill" data-s="' . $tone . '">' . self::text(ucfirst($status)) . '</span>';
    }

    private static function button(string $url, string $icon, string $text, bool $newTab = false): string
    {
        return '<a class="btn btn-default btn-sm" href="' . self::text($url) . '"' . ($newTab ? ' target="_blank" rel="noopener noreferrer"' : '') . '><span class="dnsm-i dnsm-i-' . $icon . '" aria-hidden="true"></span>' . self::text($text) . '</a>';
    }

    private static function pages(string $url, int $no, int $total, int $size): string
    {
        $last = max(1, (int) ceil($total / $size));
        if ($last === 1) return '';
        return '<p>' . ($no > 1 ? self::link("{$url}&paneldnspage=" . ($no - 1), 'Previous') . ' ' : '')
            . "Page {$no} of {$last}, {$total} in total"
            . ($no < $last ? ' ' . self::link("{$url}&paneldnspage=" . ($no + 1), 'Next') : '') . '</p>';
    }

    private static function link(string $url, string $text, bool $newTab = false): string
    {
        return '<a href="' . self::text($url) . '"' . ($newTab ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . self::text($text) . '</a>';
    }

    private static function text($v): string
    {
        return htmlspecialchars(is_scalar($v) ? (string) $v : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
