<?php

/**
 * LANG-01 (v1.10.0): the texts a customer reads, in the customer's language.
 *
 * Every text is in lang/<WHMCS language name>.php as key => text; english.php decides which
 * keys exist and what they mean. A language without a file, a missing key and a broken file
 * all give English. ":word" in a text is a place the module fills in.
 *
 * The language is English until an entry point for customers (the client area page, the
 * domain page hooks, the login button) calls forClient(). Pages for staff, logs and cron
 * jobs never do, so those stay English.
 *
 * WHMCS keeps each client's language in tblclients.language; an empty value means the
 * default. The names are those of the files in WHMCS's own lang folder:
 * https://developers.whmcs.com/languages/ and
 * https://developers.whmcs.com/addon-modules/multi-language/
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

final class PanelDnsResellerLang
{
    public const FALLBACK = 'english';

    /**
     * WHMCS language names that use another name's file. WHMCS's own "chinese" is Traditional
     * Chinese; the others are names resellers commonly add.
     */
    private const SAME_AS = [
        'portuguese'          => 'portuguese-pt',
        'portuguese-br'       => 'portuguese-pt',
        'chinese-tw'          => 'chinese',
        'chinese-traditional' => 'chinese',
        'chinese-simplified'  => 'chinese-cn',
    ];

    /** @var array<string,string>|null the texts in use; null = English, not read yet */
    private static ?array $texts = null;

    private static bool $english = true;

    /** @internal test seam: where the files are; null = the module's lang folder. */
    public static ?string $dir = null;

    /** @internal test seam; null = ask WHMCS. */
    public static ?bool $clientArea = null;

    /** Is this a page for customers? WHMCS defines CLIENTAREA on those: https://developers.whmcs.com/advanced/creating-pages/ */
    public static function inClientArea(): bool
    {
        return self::$clientArea ?? defined('CLIENTAREA');
    }

    /** Use a WHMCS language from here on. English when there is no file for it. */
    public static function set(string $language): void
    {
        $name = strtolower(trim($language));
        $own  = [];
        // The name becomes a file name, so only plain words.
        if ($name !== self::FALLBACK && preg_match('/^[a-z]+(-[a-z]+)*\z/', $name) === 1) {
            $own = self::file($name) ?: self::file(self::SAME_AS[$name] ?? '');
        }
        $english       = self::file(self::FALLBACK);
        self::$texts   = array_intersect_key($own, $english) + $english;
        self::$english = $own === [];
    }

    /**
     * The language of this client. Module calls get the client's details
     * (https://developers.whmcs.com/provisioning-modules/module-parameters/); else it is read
     * from the client's row. Anything that goes wrong here means English.
     */
    public static function forClient(array $params, int $clientId): void
    {
        $language = $params['clientsdetails']['language'] ?? null;
        try {
            if (!is_string($language) && $clientId > 0) {
                $language = \WHMCS\Database\Capsule::table('tblclients')->where('id', $clientId)->value('language');
            }
            if (!is_string($language) || trim($language) === '') {
                $language = class_exists('\\WHMCS\\Config\\Setting')
                    ? \WHMCS\Config\Setting::getValue('Language') : ($GLOBALS['CONFIG']['Language'] ?? '');
            }
        } catch (\Throwable $e) {
            $language = '';
        }
        self::set(is_string($language) ? $language : '');
    }

    /** Back to English, not read yet. */
    public static function reset(): void
    {
        self::$texts   = null;
        self::$english = true;
    }

    /** @param array<string,string|int> $with values for the ":word" places */
    public static function t(string $key, array $with = []): string
    {
        $places = [];
        foreach ($with as $name => $value) $places[':' . $name] = (string) $value;
        return strtr(self::all()[$key] ?? '', $places);
    }

    /** @return array<string,string> every text, for the templates */
    public static function all(): array
    {
        if (self::$texts === null) self::set(self::FALLBACK);
        return self::$texts;
    }

    public static function isEnglish(): bool
    {
        return self::$english;
    }

    public static function number(int $n): string
    {
        return number_format($n, 0, '', self::t('thousands'));
    }

    /** @return array<string,string> [] when there is no such file, or it is broken */
    private static function file(string $name): array
    {
        $path = (self::$dir ?? dirname(__DIR__) . '/lang') . "/{$name}.php";
        if ($name === '' || !is_file($path)) return [];
        try {
            $texts = include $path;
        } catch (\Throwable $e) {
            return [];
        }
        return is_array($texts) ? array_filter($texts, static fn (mixed $v): bool => is_string($v) && $v !== '') : [];
    }
}
