<?php

/**
 * Renders the module's client templates in tests. WHMCS ships Smarty; this repo does not,
 * so this covers the Smarty the templates use and nothing else: comments, {if}/{elseif}/
 * {else}, {foreach $a as $b}/{foreach $a as $k => $b}, {$a.b}, {$a[$b.c]}, {$a.$b}, the
 * modifiers escape, escape:'url', replace, @count, json_encode and substr, isset() and nofilter. Any other tag
 * throws, so a template cannot use something the tests did not render.
 *
 * Like WHMCS it does not escape by itself.
 */
final class MiniSmarty
{
    private const DIR = __DIR__ . '/../../modules/servers/paneldnsreseller/';

    /** What the module's ClientArea returned, as HTML. */
    public static function page(array $result): string
    {
        return isset($result['tabOverviewReplacementTemplate'])
            ? self::file($result['tabOverviewReplacementTemplate'], $result['templateVariables'] + ['dns_t' => []])
            : self::file($result['templatefile'] . '.tpl', $result['vars'] + ['dns_t' => []]);
    }

    /** @param string $tpl relative to the module folder, e.g. templates/client/overview.tpl */
    public static function file(string $tpl, array $vars): string
    {
        // LANG-01: the module passes the texts itself; page() proves that.
        return self::render((string) file_get_contents(self::DIR . $tpl), $vars + ['dns_t' => PanelDnsResellerLang::all()]);
    }

    public static function render(string $src, array $vars): string
    {
        $src = (string) preg_replace('/\{\*.*?\*\}/s', '', $src);
        $php = '';
        // As in Smarty, a brace followed by white space is not a tag (the script blocks).
        foreach (preg_split('/(\{(?=[\/$a-z])[^{}]*\})/', $src, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $php .= $i % 2 ? self::tag(substr($part, 1, -1)) : 'echo ' . var_export($part, true) . ';';
        }
        ob_start();
        try {
            (static function (array $v, string $php): void { eval($php); })($vars, $php);
        } finally {
            $out = (string) ob_get_clean();
        }
        return $out;
    }

    private static function tag(string $t): string
    {
        $t = trim($t);
        if ($t[0] === '$')                      return 'echo ' . self::expr((string) preg_replace('/\s+nofilter$/', '', $t)) . ';';
        if ($t === '/if' || $t === '/foreach')  return '}';
        if ($t === 'else')                      return '} else {';
        if (str_starts_with($t, 'if '))         return 'if (' . self::expr(substr($t, 3)) . ') {';
        if (str_starts_with($t, 'elseif '))     return '} elseif (' . self::expr(substr($t, 7)) . ') {';
        if (preg_match('/^foreach (\$[\w.]+) as (?:\$(\w+) => )?\$(\w+)$/', $t, $m) === 1) {
            $key = $m[2] !== '' ? "\$v['{$m[2]}'] => " : '';
            return 'foreach (' . self::expr($m[1]) . " ?? [] as {$key}\$v['{$m[3]}']) {";
        }
        throw new \LogicException("MiniSmarty: unsupported tag {{$t}}");
    }

    private static function expr(string $e): string
    {
        // isset() first: its argument must stay a plain variable.
        $e = (string) preg_replace_callback('/\$\w+(?:\.\$?\w+|\[\$[\w.]+\])*(?:\|@?\w+(?::(?:\'[^\']*\'|\w+|\$[\w.]+))*)*/', static function (array $m): string {
            $mods = explode('|', $m[0]);
            $out  = self::variable(array_shift($mods));
            foreach ($mods as $mod) {
                preg_match_all('/(?:^|:)(\'[^\']*\'|[^:]+)/', $mod, $a);
                $args = $a[1];
                $out  = match ($args[0]) {
                    'escape'      => ($args[1] ?? '') === "'url'" ? "rawurlencode((string) ({$out} ?? ''))" : "htmlspecialchars((string) ({$out} ?? ''), ENT_QUOTES, 'UTF-8')",
                    'replace'     => 'str_replace(' . $args[1] . ', (string) (' . ($args[2][0] === '$' ? self::variable($args[2]) : $args[2]) . " ?? ''), (string) ({$out} ?? ''))",
                    '@count'      => "count({$out} ?? [])",
                    'json_encode' => "json_encode({$out} ?? null)",
                    'substr'      => "substr((string) {$out}, {$args[1]}, {$args[2]})",
                    default       => throw new \LogicException("MiniSmarty: unsupported modifier {$mod}"),
                };
            }
            return $mods === [] ? "({$out} ?? null)" : $out;
        }, $e);
        return (string) preg_replace('/isset\(\((.+?) \?\? null\)\)/', 'isset($1)', $e);
    }

    private static function variable(string $s): string
    {
        $s = (string) preg_replace_callback('/\[(\$[\w.]+)\]/', static fn (array $m) => '[' . self::variable($m[1]) . ']', $s);
        preg_match('/^\$(\w+)(.*)$/s', $s, $m);
        $rest = (string) preg_replace_callback('/\.(\$?)(\w+)/', static fn (array $p) => $p[1] !== '' ? "[\$v['{$p[2]}']]" : "['{$p[2]}']", $m[2]);
        return "\$v['{$m[1]}']" . $rest;
    }
}
