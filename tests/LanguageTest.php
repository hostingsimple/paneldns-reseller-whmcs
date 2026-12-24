<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Authentication\CurrentUser;
use WHMCS\Database\Capsule;

/**
 * LANG-01 (v1.10.0): everything a customer reads comes from lang/, in their own language.
 *
 * @covers \PanelDnsResellerLang
 */
final class LanguageTest extends TestCase
{
    private const MODULE = __DIR__ . '/../modules/servers/paneldnsreseller/';

    private ?string $dir = null;

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        PanelDnsResellerLang::reset();
    }

    protected function tearDown(): void
    {
        if ($this->dir !== null) {
            array_map('unlink', glob($this->dir . '/*'));
            rmdir($this->dir);
        }
        PanelDnsResellerLang::$dir = PanelDnsResellerLang::$clientArea = null;
        PanelDnsResellerLang::reset();
        PanelDnsResellerService::$apiFactory = null;
        unset($GLOBALS['CONFIG']['Language'], $GLOBALS['__local_api_handler'], $_SERVER['REQUEST_METHOD']);
        CurrentUser::reset();
        Capsule::reset();
        \WHMCS\Cache\Store::clear();
        $_SESSION = $_GET = $_POST = $_REQUEST = [];
    }

    /** @param array<string,string> $files name => PHP source */
    private function files(array $files): void
    {
        $this->dir = sys_get_temp_dir() . '/pdr-lang-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        foreach ($files as $name => $src) file_put_contents("{$this->dir}/{$name}.php", $src);
        PanelDnsResellerLang::$dir = $this->dir;
        PanelDnsResellerLang::reset();
    }

    /** @return array<string,string> */
    private static function texts(string $language): array
    {
        return include self::MODULE . "lang/{$language}.php";
    }

    // ── Which language ─────────────────────────────────────────────────────────

    public function test_a_text_missing_in_a_language_is_shown_in_english(): void
    {
        $this->files([
            'english' => '<?php return ["a" => "One", "b" => "Two :n", "c" => "Three"];',
            'spanish' => '<?php return ["a" => "Uno", "b" => "", "c" => 3, "other" => "x"];',
        ]);
        PanelDnsResellerLang::set('Spanish');
        $this->assertSame(['a' => 'Uno', 'b' => 'Two :n', 'c' => 'Three'], array_merge(['a' => 1, 'b' => 1, 'c' => 1], PanelDnsResellerLang::all()));
        $this->assertSame('Two 5', PanelDnsResellerLang::t('b', ['n' => 5]));
        $this->assertFalse(PanelDnsResellerLang::isEnglish());
    }

    public function test_a_broken_or_unknown_file_gives_english(): void
    {
        $this->files([
            'english' => '<?php return ["a" => "One"];',
            'spanish' => '<?php return [',
            'french'  => '<?php return "no";',
        ]);
        foreach (['spanish', 'french', 'klingon', '', '../english', 'english.php', "spanish\n"] as $name) {
            PanelDnsResellerLang::set($name);
            $this->assertSame('One', PanelDnsResellerLang::t('a'), $name);
            $this->assertTrue(PanelDnsResellerLang::isEnglish(), $name);
        }
    }

    public function test_the_client_s_language_then_the_default_of_whmcs(): void
    {
        $this->files([
            'english' => '<?php return ["a" => "One"];',
            'spanish' => '<?php return ["a" => "Uno"];',
            'french'  => '<?php return ["a" => "Un"];',
        ]);
        $GLOBALS['CONFIG']['Language'] = 'french';
        $read = [];
        Capsule::$handler = function (FakeQuery $q, string $op, $col) use (&$read) {
            $read[] = [$q->baseTable(), $q->whereValue('id'), $col];
            return $q->whereValue('id') === 7 ? 'spanish' : '';
        };

        PanelDnsResellerLang::forClient(['clientsdetails' => ['language' => 'spanish']], 9);
        $this->assertSame('Uno', PanelDnsResellerLang::t('a'));
        $this->assertSame([], $read, 'no query when WHMCS passed it');

        PanelDnsResellerLang::forClient([], 7);
        $this->assertSame('Uno', PanelDnsResellerLang::t('a'));
        $this->assertSame([['tblclients', 7, 'language']], $read);

        PanelDnsResellerLang::forClient([], 8); // no language of their own
        $this->assertSame('Un', PanelDnsResellerLang::t('a'));

        Capsule::$handler = static function (): void { throw new \RuntimeException('db'); };
        PanelDnsResellerLang::forClient([], 7);
        $this->assertSame('One', PanelDnsResellerLang::t('a'), 'a failure is English, never an error');
    }

    public function test_the_api_s_english_is_not_shown_in_another_language(): void
    {
        $this->files([
            'english' => '<?php return ' . var_export(self::texts('english'), true) . ';',
            'spanish' => '<?php return ["refused" => "No se pudo.", "locked" => "Bloqueado."];',
        ]);
        $unknown = ['status' => 422, 'error' => 'Record content must be a valid IPv4 address.'];
        $this->assertSame('The value must be a valid IPv4 address.', PanelDnsResellerText::forApiError($unknown));
        PanelDnsResellerLang::set('spanish');
        $this->assertSame('No se pudo.', PanelDnsResellerText::forApiError($unknown));
        $this->assertSame('Bloqueado.', PanelDnsResellerText::forApiError(['status' => 422, 'error' => 'This record is protected.']), 'a known one is translated');
    }

    public function test_the_login_button_is_english_for_staff_and_translated_for_customers(): void
    {
        $this->files([
            'english' => '<?php return ["open_portal" => "Open", "not_ready" => "Not ready"];',
            'spanish' => '<?php return ["open_portal" => "Abrir", "not_ready" => "Aun no"];',
        ]);
        $params = ['serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'clientsdetails' => ['language' => 'spanish'], 'model' => (object) ['id' => 500, 'dedicatedip' => '']];
        PanelDnsResellerService::$apiFactory = static fn () => new FakeApi();
        Capsule::$handler = static fn (FakeQuery $q, string $op, $col) => $q->baseTable() === 'tblclients' && $col === 'language' ? 'spanish' : null;
        CurrentUser::signIn(1, 7, 1);

        $this->assertSame('Open', paneldnsreseller_MetaData()['ServiceSingleSignOnLabel']);
        $this->assertSame('Not ready', PanelDnsResellerService::clientSso($params)['errorMsg']);
        PanelDnsResellerLang::$clientArea = true;
        $this->assertSame('Abrir', paneldnsreseller_MetaData()['ServiceSingleSignOnLabel']);
        PanelDnsResellerLang::reset();
        $this->assertSame('Aun no', PanelDnsResellerService::clientSso($params)['errorMsg']);
    }

    // ── Nothing written in the code ────────────────────────────────────────────

    public function test_every_text_that_is_used_exists_and_every_text_is_used(): void
    {
        $src = '';
        foreach (array_merge(glob(self::MODULE . '*.php'), glob(self::MODULE . 'lib/PanelDnsReseller*.php'), [self::MODULE . 'lib/EmbeddedDnsManager.php'], glob(self::MODULE . 'templates/client/*')) as $path) {
            $src .= file_get_contents($path);
        }
        $texts = self::texts('english');

        preg_match_all('/\$dns_t\.(\w+)|(?:self::t|Lang::t|buttonText)\(\'(\w+)\'\s*[,)]/', $src, $m);
        $used = array_filter(array_unique(array_merge($m[1], $m[2])));
        $this->assertGreaterThan(250, count($used));
        $this->assertSame([], array_values(array_diff($used, array_keys($texts))), 'used but not in english.php');

        $fields = [];
        foreach (PanelDnsResellerRecord::GUIDED as $type => $parts) {
            foreach ($parts as $key => $part) {
                $fields[] = $name = strtolower("{$type}_{$key}");
                $fields[] = $name . '_help'; // optional
                foreach ($part['options'] ?? [] as $v => $label) if ($label === '') $fields[] = "{$name}_{$v}";
                $this->assertArrayHasKey($name, $texts);
            }
        }
        foreach (PanelDnsResellerRecord::GUIDED as $type => $parts) {
            foreach ($parts as $key => $part) {
                foreach ($part['options'] ?? [] as $v => $label) {
                    if ($label === '') $this->assertArrayHasKey(strtolower("{$type}_{$key}_{$v}"), $texts);
                }
            }
        }
        foreach (array_keys(PanelDnsResellerText::RECORD_TYPES) as $type) $fields[] = 'type_' . strtolower($type);
        $this->assertSame([], array_values(array_filter(
            array_diff(array_keys($texts), $used, $fields),
            static fn (string $key): bool => !str_contains($src, "'{$key}'")
        )), 'in english.php but not used');
    }

    public function test_no_template_has_a_text_of_its_own(): void
    {
        foreach (glob(self::MODULE . 'templates/client/*.tpl') as $path) {
            $t = (string) preg_replace(['/\{\*.*?\*\}/s', '/<(style|script)\b.*?<\/\1>/s'], '', (string) file_get_contents($path));
            preg_match_all('/\s(?:title|alt|placeholder|aria-label|data-[a-z-]+)="([^"]*)"/', $t, $attributes);
            foreach ($attributes[1] as $value) {
                $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{2,} |^[A-Z][a-z]+$/', (string) preg_replace('/\{[^{}]*\}/', '', $value), basename($path));
            }
            $text = (string) preg_replace(['/\{[^{}]*\}/', '/<[^>]*>/'], ['', ' '], $t);
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', str_replace(' www ', '', $text), basename($path));
        }
        $this->assertDoesNotMatchRegularExpression('/[\'"][A-Z][a-z]+ [a-z]/', (string) file_get_contents(self::MODULE . 'templates/client/dns.js'));
    }

    /**
     * Every page with English replaced by «English»: whatever is outside the marks was not
     * taken from the language files.
     *
     * @dataProvider pageProvider
     */
    public function test_a_page_shows_only_texts_from_the_language_files(string $action, array $get, string $status): void
    {
        $marked = array_map(static fn (string $t): string => "«{$t}»", self::texts('english'));
        $marked['html_lang'] = 'xx';
        $this->files(['english' => '<?php return ' . var_export(self::texts('english'), true) . ';', 'spanish' => '<?php return ' . var_export($marked, true) . ';']);

        $html = CustomerTextTest::render($action, $get, $status, 'spanish');
        $doc  = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8">' . $html);
        $x = new \DOMXPath($doc);
        $this->assertStringContainsString('«', $html);
        $texts = [];
        foreach ($x->query('//text()[not(ancestor::style) and not(ancestor::script)] | //@aria-label | //@title | //@placeholder') as $node) $texts[] = $node->nodeValue;
        foreach ($texts as $text) {
            do {
                $text = (string) preg_replace('/«[^«»]*»/u', '', $text, -1, $n);
            } while ($n > 0);
            // What is left may be data: names, addresses, types, numbers, product names.
            foreach (array_merge(array_values(PanelDnsResellerText::RECORD_EXAMPLES), CustomerTextTest::DATA) as $data) $text = str_replace($data, '', $text);
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{2,}/', $text);
        }
    }

    public static function pageProvider(): array
    {
        return array_map(static fn (array $p): array => array_slice($p, 0, 3), CustomerTextTest::pageProvider());
    }
}
