<?php

use PHPUnit\Framework\TestCase;

/**
 * TPL-ATTR-01: whatever a zone, a record or a message contains, it is shown as text.
 *
 * Up to 1.9.5 zones-list.tpl and zone-records.tpl had
 * onsubmit="return confirm('…' + {$zone.name|json_encode} + '…');". json_encode emits
 * literal double quotes, which ended the attribute early: the browser submitted "Delete"
 * with no confirmation, and the template was an attribute-injection point held shut only
 * by zone-name validation.
 *
 * Since v1.10.0 the pages have no event-handler attributes at all (deleting has its own
 * page, DELETE-CONFIRM-01), so the two tests of the old confirm() handlers are replaced by
 * rendering every template with hostile values and parsing the result.
 */
final class TemplateAttributeEscapingTest extends TestCase
{
    private const DIR = __DIR__ . '/../modules/servers/paneldnsreseller/templates/client/';

    private static function source(string $tpl): string
    {
        // Smarty comments are not output.
        return (string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents(self::DIR . $tpl));
    }

    private const HOSTILE = 'x" onmouseover="alert(1)" a="<img src=x onerror=alert(2)>\'</script><script>alert(3)</script>';

    /** Every template with the hostile text in every value the API, WHMCS or the customer supplies. */
    public static function hostilePageProvider(): array
    {
        $h    = self::HOSTILE;
        $zone = ['id' => 9, 'name' => $h, 'live' => true, 'state' => ['label' => $h, 'help' => $h], 'last_checked' => $h];
        $record = ['id' => $h, 'name' => $h, 'type' => $h, 'content' => $h, 'host' => $h, 'lock' => '', 'shows_priority' => true, 'priority' => $h, 'note' => $h];
        $form = ['record_id' => 5, 'name' => $h, 'type' => 'A', 'type_fixed' => false, 'content' => $h, 'ttl' => $h, 'priority' => $h, 'note' => $h, 'raw' => $h, 'parts' => [], 'is_guided' => false];
        $find = ['dns_search' => $h, 'show_search' => true, 'pager' => ['page' => 2, 'pages' => 3, 'prev' => 1, 'next' => 3]];
        $field = ['name' => $h, 'label' => $h, 'help' => $h, 'value' => $h];
        $look = $find + ['kind' => $h, 'kinds' => [$h], 'found' => 1, 'show_notes' => true, 'labels' => PanelDnsResellerText::valueLabels(), 'names' => PanelDnsResellerText::NAME_EXAMPLES,
            'ns_check' => null, 'guided' => [['type' => $h, 'on' => true, 'raw' => $h, 'example' => $h, 'fields' => [$field + ['options' => []], $field + ['options' => [['value' => $h, 'label' => $h, 'selected' => true]]]]]]];
        $page = ['service_id' => 500, 'flash' => ['type' => 'error', 'msg' => $h], 'csrf' => $h, 'token' => $h, 'ui_css' => '', 'ui_js' => ''];
        $limits = ['zones_total' => 1, 'zones_limit' => 5, 'at_limit' => false, 'available' => [$h]];
        return [
            'zones-list'    => ['zones-list', $page + $limits + $find + ['zones' => [$zone], 'error' => null]],
            'zone-scan'     => ['zone-scan', $page + ['zone' => $zone, 'zone_live' => true, 'can_look' => true, 'scanned' => true, 'complete' => false, 'answered' => true, 'ready' => 1,
                'rows' => [['id' => $h, 'state' => 'new', 'why' => $h] + $record, ['id' => $h, 'state' => 'no', 'why' => $h, 'type' => 'MX'] + $record]]],
            'email-setup'   => ['email-setup', $page + ['zone' => $zone, 'mail_services' => [$h => $h], 'mail' => $h, 'label' => $h, 'mx' => $h, 'error' => $h, 'plan' => [
                'changes' => [['do' => 'change', 'id' => 5, 'name' => $h, 'type' => 'MX', 'content' => $h, 'priority' => $h, 'old' => $h]],
                'already' => [$h], 'problems' => [$h], 'replaces' => true, 'hash' => $h,
            ]]],
            'nameservers'   => ['nameservers', $page + ['zone' => $zone, 'zone_live' => true, 'new_ns' => [$h], 'old_ns' => [$h], 'can' => true, 'why' => $h, 'is_set' => false,
                'plan' => $h, 'is_empty' => true, 'can_look' => true, 'check' => ['state' => 'elsewhere', 'seen' => [$h], 'when' => $h]]],
            'by hand'       => ['nameservers', $page + ['zone' => $zone, 'zone_live' => true, 'new_ns' => [$h], 'old_ns' => [], 'can' => false, 'why' => $h, 'is_set' => false,
                'plan' => $h, 'is_empty' => false, 'can_look' => false, 'check' => null]],
            'zone-records'  => ['zone-records', $page + $look + [
                'zone' => $zone, 'zone_live' => true, 'has_history' => true, 'has_redirects' => true, 'lookups' => $h,
                'certificates' => [['bad' => true, 'text' => $h], ['bad' => false, 'text' => $h]], 'records' => [$record, ['lock' => $h] + $record], 'records_total' => 2, 'records_limit' => 100,
                'error' => null, 'form' => $form, 'types' => PanelDnsResellerText::recordTypes(), 'examples' => PanelDnsResellerText::RECORD_EXAMPLES,
                'nameservers' => [$h], 'dnssec' => ['enabled' => true, 'ds_records' => [$h], 'last_synced' => $h, 'disable_pending' => false],
            ]],
            'a kept type'   => ['zone-records', $page + $look + [
                'zone' => $zone, 'zone_live' => true, 'has_history' => false, 'has_redirects' => false, 'lookups' => '', 'certificates' => [], 'records' => [], 'records_total' => 0, 'records_limit' => 0, 'error' => $h,
                'form' => ['type' => $h, 'type_fixed' => true] + $form, 'types' => [], 'examples' => [], 'nameservers' => [], 'dnssec' => null,
            ]],
            'zone-history'  => ['zone-history', $page + $find + ['zone' => $zone, 'error' => null, 'changes' => [
                ['id' => $h, 'when' => $h, 'did' => $h, 'who' => $h, 'type' => $h, 'host' => $h, 'was' => $h, 'is_undo' => true, 'undo' => true, 'why_not' => $h,
                    'before' => ['type' => $h, 'content' => $h, 'priority' => $h, 'ttl' => $h], 'after' => ['type' => $h, 'content' => $h, 'priority' => $h, 'ttl' => $h]],
                ['id' => 1, 'when' => $h, 'did' => $h, 'who' => $h, 'type' => $h, 'host' => $h, 'was' => '', 'is_undo' => false, 'undo' => false, 'why_not' => $h, 'before' => null, 'after' => null],
            ]]],
            'history error' => ['zone-history', $page + $find + ['zone' => $zone, 'error' => $h, 'changes' => []]],
            'redirects'     => ['zone-redirects', $page + ['zone' => $zone, 'zone_live' => true, 'error' => null,
                'redirects' => [['id' => $h, 'host' => $h, 'target' => $h, 'parked' => false, 'state' => $h, 'help' => $h]],
                'form' => ['id' => $h, 'host' => $h, 'name' => $h, 'target' => $h, 'code' => 308, 'keep_path' => true, 'keep_query' => true, 'enabled' => true, 'parked' => false]]],
            'new redirect'  => ['zone-redirects', $page + ['zone' => $zone, 'zone_live' => true, 'error' => null, 'redirects' => [],
                'form' => ['id' => 0, 'host' => '', 'name' => $h, 'target' => $h, 'code' => 301, 'keep_path' => false, 'keep_query' => false, 'enabled' => true, 'parked' => false]]],
            'redirect-delete' => ['redirect-delete', $page + ['zone' => $zone, 'records' => true, 'redirect' => ['id' => $h, 'host' => $h]]],
            'zone-create'   => ['zone-create', $page + $limits + ['name' => $h, 'any_name' => true, 'show_input' => true]],
            'zone-import'   => ['zone-import', $page + ['zones' => [$zone, $zone], 'chosen' => $zone, 'zone_file' => $h, 'import_max' => 5, 'import_max_label' => '5']],
            'import choice' => ['zone-import', $page + ['zones' => [$zone, $zone], 'chosen' => null, 'zone_file' => '', 'import_max' => 5, 'import_max_label' => '5']],
            'zone-delete'   => ['zone-delete', $page + ['zone' => $zone, 'typed' => $h]],
            'record-delete' => ['record-delete', $page + ['zone' => $zone, 'record' => $record]],
            'overview'      => ['overview', $page + [
                'serviceid' => 500, 'paneldns_sub_client_id' => 42, 'paneldns_can_manage' => false, 'paneldns_manage_reason' => $h, 'paneldns_notice' => $h,
                'service_suspended' => true, 'unpaidInvoice' => $h, 'paneldns_status' => 'active', 'paneldns_usage' => ['zones' => $h, 'records' => $h],
                'paneldns_limits' => ['zones' => 5, 'records' => 5], 'paneldns_error' => $h, 'paneldns_nameservers' => [$h],
                'paneldns_zones_health' => [['name' => $h, 'label' => $h, 'help' => $h]],
            ]],
            'sso-redirect'  => ['sso-redirect', ['ui_css' => '', 'redirect_url' => 'https://dns.acme.test/?' . $h]],
        ];
    }

    /** @dataProvider hostilePageProvider */
    public function test_markup_in_a_value_stays_text(string $tpl, array $vars): void
    {
        $html = MiniSmarty::file("templates/client/{$tpl}.tpl", $vars);
        $doc  = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"><!doctype html><html><body>' . $html . '</body></html>');
        $x = new \DOMXPath($doc);

        $this->assertStringContainsString('onmouseover=', $doc->textContent . (string) $x->evaluate('string(//@value[contains(.,"onmouseover")])'), 'the value was rendered');
        $this->assertSame(0, $x->query('//@*[starts-with(name(), "on")]')->length, 'no event handler');
        $this->assertSame(0, $x->query('//img')->length);
        // The module's own scripts only: none may have been added by a value.
        $this->assertSame(substr_count((string) file_get_contents(self::DIR . $tpl . '.tpl'), '<script'), $x->query('//script')->length);
        foreach ($x->query('//input[@type="hidden"][@name="csrf"]') as $input) {
            $this->assertSame(self::HOSTILE, $input->getAttribute('value'), 'the attribute holds the whole value');
        }
    }

    /** @dataProvider badUrlProvider */
    public function test_the_control_panel_link_must_be_https(string $url): void
    {
        $html = MiniSmarty::file('templates/client/sso-redirect.tpl', ['ui_css' => '', 'redirect_url' => $url]);
        $this->assertStringNotContainsString('<a ', $html);
    }

    public static function badUrlProvider(): array
    {
        return [['javascript:alert(1)'], ['http://dns.acme.test/'], ['//dns.acme.test/'], ['']];
    }

    public function test_every_form_that_changes_something_is_a_post_with_the_security_code(): void
    {
        foreach (glob(self::DIR . '*.tpl') as $path) {
            preg_match_all('/<form\b.*?<\/form>/s', self::source(basename($path)), $forms);
            foreach ($forms[0] as $form) {
                // SEARCH-01 (v1.10.0): a search or a preview changes nothing. It is a GET to a
                // page, never to a do-* action (those answer to POST only).
                if (str_starts_with($form, '<form method="get" action="clientarea.php#dns-manager"')) {
                    $this->assertMatchesRegularExpression('/name="customAction" value="(zones|records|email)"/', $form);
                    $this->assertStringNotContainsString('$csrf', $form, 'the code never goes into an address');
                    continue;
                }
                $this->assertStringStartsWith('<form method="post"', $form, basename($path));
                $this->assertStringContainsString('name="csrf" value="{$csrf|escape}"', $form, basename($path));
            }
        }
    }

    public function test_no_template_outputs_a_variable_inside_an_event_handler_or_json_outside_a_script(): void
    {
        foreach (glob(self::DIR . '*.tpl') as $path) {
            $src = self::source(basename($path));
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=\s*"[^"]*\{\$/i', $src,
                basename($path) . ': server values reach a handler through an escaped data- attribute');

            $outsideScripts = (string) preg_replace('/<script\b.*?<\/script>/is', '', $src);
            $this->assertStringNotContainsString('json_encode', $outsideScripts,
                basename($path) . ': json_encode output belongs in a <script> block, not an attribute');
        }
    }
}
