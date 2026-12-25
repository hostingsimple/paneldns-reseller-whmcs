<?php

/**
 * STAFF-CARD-01: reads the card on the service page back into label => HTML, so a test can
 * check one value exactly. 'title', 'status', 'links' and 'version' are the parts without a label
 * and 'alerts' holds every message box.
 */
final class StaffCard
{
    /** @return array<string,string> */
    public static function read(string $html): array
    {
        $html = (string) preg_replace(['/<style>.*?<\/style>/s', '/<progress.*?<\/progress>/s'], '', $html);
        $part = static fn (string $re): string => preg_match($re, $html, $m) ? $m[1] : '';
        preg_match_all('/<div class="alert[^"]*"[^>]*>(.*?)<\/div>/s', $html, $alerts);
        $out = [
            'title'   => $part('/<div class="dnsm-title"><strong>(.*?)<\/strong>/s'),
            'status'  => $part('/<div class="dnsm-title">.*?<span class="dnsm-pill"[^>]*>(.*?)<\/span>/s'),
            'links'   => $part('/<div class="dnsm-actions">(.*?)<\/div>/s'),
            'alerts'  => implode("\n", $alerts[1]),
            'version' => $part('/<p class="dnsm-help">Module version (.*?)<\/p>/s'),
        ];
        preg_match_all('/<dt>(.*?)<\/dt><dd[^>]*>(.*?)<\/dd>/s', $html, $rows, PREG_SET_ORDER);
        foreach ($rows as [, $label, $value]) {
            if (isset($out[$label])) throw new RuntimeException("Two rows are called {$label}");
            $out[$label] = $value;
        }
        return $out;
    }
}
