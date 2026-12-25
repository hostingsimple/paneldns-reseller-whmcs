<?php

/**
 * STAFF-CARD-01: the service page in the WHMCS admin area shows one card instead of ten rows.
 * WHMCS prints each AdminServicesTabFields value as HTML in its own table row, so the card
 * brings its styles along. Every value that reaches card() is HTML that was escaped already.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

final class PanelDnsResellerStaffCard
{
    public static function message(string $kind, string $html): string
    {
        return self::wrap('<div class="alert alert-' . $kind . '" style="margin:0">' . $html . '</div>');
    }

    public static function card(array $c): string
    {
        $h = '<div class="dnsm-hero"><div class="dnsm-hero-top"><span class="dnsm-tile" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span>'
            . '<div class="dnsm-hero-text"><div class="dnsm-title"><strong>' . ('PanelDNS Sub-client ID ' . (int) $c['id']) . '</strong>'
            . ($c['status'] !== '' ? '<span class="dnsm-pill" data-s="' . $c['tone'] . '">' . htmlspecialchars($c['status'], ENT_QUOTES, 'UTF-8') . '</span>' : '') . '</div>'
            . '</div>'
            . ($c['link'] !== '' ? '<div class="dnsm-actions">' . $c['link'] . '</div>' : '') . '</div></div>';
        foreach ($c['alerts'] as [$kind, $html]) $h .= '<div class="alert alert-' . $kind . '">' . $html . '</div>';
        if (!empty($c['meters'])) {
            $h .= '<dl class="dnsm-kv dnsm-meters">';
            foreach ($c['meters'] as [$label, $value, $of]) {
                $pct = $of !== null && $of[1] > 0 ? (int) min(100, round($of[0] * 100 / $of[1])) : null;
                $h  .= "<div><dt>{$label}</dt><dd class=\"dnsm-num\">{$value}" . ($pct !== null
                    ? '<progress max="100" value="' . $pct . '"' . ($pct >= 100 ? ' data-s="bad"' : ($pct >= 80 ? ' data-s="warn"' : '')) . ' aria-hidden="true"></progress>' : '') . '</dd></div>';
            }
            $h .= '</dl>';
        }
        foreach (['facts', 'extras'] as $part) {
            if (empty($c[$part])) continue;
            $h .= '<dl class="dnsm-kv dnsm-rule">';
            foreach ($c[$part] as $label => $value) $h .= "<div><dt>{$label}</dt><dd>{$value}</dd></div>";
            $h .= '</dl>';
        }
        return self::wrap($h . ($c['more'] ?? '') . ($c['version'] !== '' ? '<p class="dnsm-help">Module version ' . $c['version'] . '</p>' : ''));
    }

    private static function wrap(string $html): string
    {
        return '<style>' . file_get_contents(__DIR__ . '/staff.css') . '</style><div class="dnsm dnsm-staff dnsm-card">' . $html . '</div>';
    }
}
