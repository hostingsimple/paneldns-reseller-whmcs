<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/Css.php';

/**
 * The stylesheets work inside someone else's theme: they touch nothing outside our own wrapper,
 * load nothing from elsewhere and stay readable on light and dark backgrounds.
 */
final class StyleTest extends TestCase
{
    private const DIR = __DIR__ . '/../modules/servers/paneldnsreseller/';

    public static function sheets(): array
    {
        $read = static fn (string $pattern): string => implode('', array_map('file_get_contents', glob(self::DIR . $pattern)));
        return [
            'customer pages' => [$read('templates/client/dns.css'), $read('templates/client/*.tpl') . $read('templates/client/dns.js')],
            'staff'          => [$read('lib/staff.css'), $read('lib/PanelDnsResellerStaff*.php') . self::named($read('lib/PanelDnsResellerStaffView.php'))],
        ];
    }

    /** Icons that are a parameter: button($url, 'out', …) and none('globe', …). */
    private static function named(string $php): string
    {
        preg_match_all('/self::(?:button\([^\n]*?, |none\()\'(\w+)\', /', $php, $m);
        return 'dnsm-i-' . implode(' dnsm-i-', $m[1]);
    }

    /** @dataProvider sheets */
    public function test_nothing_outside_our_wrapper_is_styled(string $css): void
    {
        $rules = Css::rules($css);
        $this->assertGreaterThan(80, count($rules));
        foreach (array_keys($rules) as $key) {
            $selector = substr($key, strpos($key, '|') + 1);
            $this->assertMatchesRegularExpression('/^(\.dnsm|#dnsm-|\.pdns-|\.paneldns-)/', $selector, 'starts with a name of ours');
        }
        // rem follows the theme's root size, which is 10px in Bootstrap 3.
        $this->assertDoesNotMatchRegularExpression('/[\d.]rem\b|@import|url\((?!"data:image\/svg)|position:\s*fixed/', $css);
        $this->assertSame(substr_count($css, '{'), substr_count($css, '}'));
    }

    /** @dataProvider sheets */
    public function test_every_label_colour_is_readable_on_its_ground(string $css): void
    {
        $rules = Css::rules($css);
        $seen  = 0;
        foreach (['|.dnsm', '|.dnsm[data-tone=dark]'] as $tone) {
            $c = Css::colours($rules[$tone] ?? '');
            foreach ($c as $name => $hex) {
                if (!isset($c[$name . '-bg'])) continue;
                $this->assertGreaterThanOrEqual(4.5, Css::contrast($hex, $c[$name . '-bg']), "{$tone} {$name}");
                $seen++;
            }
        }
        $this->assertSame(14, $seen, 'seven labels, light and dark');
        // The word Delete, and the ring around what has the keyboard, on the page itself.
        foreach (['|.dnsm' => '#ffffff', '|.dnsm[data-tone=dark]' => '#1f2430'] as $tone => $page) {
            preg_match_all('/--(d-danger|d-focus):\s*(#[0-9a-f]{6})/', $rules[$tone], $m, PREG_SET_ORDER);
            $this->assertCount(2, $m);
            foreach ($m as [, $name, $hex]) $this->assertGreaterThanOrEqual($name === 'd-focus' ? 3 : 4.5, Css::contrast($hex, $page), "{$tone} {$name}");
        }
    }

    /** @dataProvider sheets */
    public function test_every_icon_that_is_used_is_drawn(string $css, string $source): void
    {
        preg_match_all('/dnsm-i-(\w+)/', $source, $m);
        $this->assertNotSame([], $m[1]);
        foreach (array_unique($m[1]) as $icon) $this->assertStringContainsString(".dnsm-i-{$icon} {", $css);
    }

    /** The two files share their first part, so a change to one belongs in the other. */
    public function test_staff_and_customer_pages_share_one_look(): void
    {
        [$shared, $own] = explode('/* Staff screens in WHMCS', (string) file_get_contents(self::DIR . 'lib/staff.css'), 2);
        $customer = Css::rules((string) file_get_contents(self::DIR . 'templates/client/dns.css'));
        $this->assertNotSame('', $own);
        foreach (Css::rules($shared) as $key => $body) {
            if (!str_contains($key, '.dnsm-i-')) $this->assertSame($customer[$key] ?? null, $body, $key);
        }
    }
}
