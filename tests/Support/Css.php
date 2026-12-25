<?php

/** Reads our own stylesheets for StyleTest: plain rules, comments and one level of @media. */
final class Css
{
    /** @return array<string,string> "media|selector" => its declarations, in order */
    public static function rules(string $css): array
    {
        $css = (string) preg_replace('/\/\*.*?\*\//s', '', $css);
        $out = [];
        $add = static function (string $media, string $css) use (&$out): void {
            preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
            foreach ($rules as [, $selectors, $body]) {
                foreach (preg_split('/,(?![^(]*\))/', $selectors) as $s) {
                    $key = $media . '|' . trim((string) preg_replace('/\s+/', ' ', $s));
                    $out[$key] = trim(($out[$key] ?? '') . ' ' . trim((string) preg_replace('/\s+/', ' ', $body)));
                }
            }
        };
        $rest = preg_replace_callback('/(@[^{;]+)\{((?:[^{}]+\{[^{}]*\})*[^{}]*)\}/s', static function (array $m) use ($add): string {
            $add(trim($m[1]), $m[2]);
            return '';
        }, $css);
        $add('', (string) $rest);
        return $out;
    }

    /** The colours (`--name: #hex`) of one rule. @return array<string,string> */
    public static function colours(string $declarations): array
    {
        preg_match_all('/--([\w-]+):\s*(#[0-9a-f]{3,6})\b/i', $declarations, $m);
        return array_combine($m[1], $m[2]);
    }

    /** WCAG contrast of two hex colours. */
    public static function contrast(string $a, string $b): float
    {
        $light = static function (string $hex): float {
            $hex = ltrim($hex, '#');
            if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
            $l = array_map(static function (string $h): float {
                $v = hexdec($h) / 255;
                return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split($hex, 2));
            return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
        };
        [$x, $y] = [$light($a), $light($b)];
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
