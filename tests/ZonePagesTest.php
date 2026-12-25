<?php

require_once __DIR__ . '/Support/DnsPageCase.php';

/**
 * HISTORY-01, REDIRECTS-01, REDIRECT-ZONE-01, ZONE-INFO-01, ZONE-LINK-01, ON-BEHALF-01 and
 * QUEUE-FULL-01 (v1.10.0): what else a customer can see and do for one domain.
 *
 * @covers \PanelDnsResellerZonePages
 * @covers \PanelDnsResellerApi
 */
final class ZonePagesTest extends DnsPageCase
{
    private const CHANGES   = '/api/v1/zones/9/changes';
    private const REDIRECTS = '/api/v1/url-redirects';
    private const BEHALF    = 'X-PanelDNS-On-Behalf-Of: sub-client';

    /** @var list<array> */
    private array $list = [];

    private static function change(array $with = []): array
    {
        $rec = ['name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => 300, 'priority' => null];
        return $with + ['id' => 31, 'at' => '2026-12-20T10:00:00Z', 'action' => 'record.created', 'made_by' => 'you', 'type' => 'A', 'name' => 'www',
            'before' => null, 'after' => $rec, 'undo_of' => null, 'can_undo' => true, 'undo_blocked' => null];
    }

    private static function redirect(array $with = []): array
    {
        return $with + ['id' => 21, 'hostname' => 'www.example.com', 'zone_id' => 9, 'mode' => 'redirect', 'target_url' => 'https://www.example.net/', 'status_code' => 301,
            'keep_path' => false, 'keep_query' => false, 'enabled' => true, 'records_managed' => true, 'verification' => 'pd-verify-abc', 'dns_target' => ['a' => ['203.0.113.77']], 'status' => null];
    }

    /** A PanelDNS that has the changes of zone 9. */
    private function withHistory(array $rows, ?int $total = null): void
    {
        $this->api->on('GET', self::CHANGES, fn (array $q) => FakeApi::json(200, ['ok' => true, 'data' => $rows, 'meta' => ['page' => (int) ($q['page'] ?? 1), 'per_page' => 25, 'total' => $total ?? count($rows)]]));
    }

    /** A PanelDNS that has web redirects. */
    private function withRedirects(array $rows = []): void
    {
        $this->list = $rows;
        $this->api
            ->on('GET', self::REDIRECTS, fn () => self::listing($this->list, 100))
            ->on('GET', '/api/v1/zones', function (array $q) {
                $all = [$this->zone, ['id' => 77, 'name' => 'shop.example.com', 'sub_client_id' => 41]];
                return self::listing(array_values(array_filter($all, static fn ($z) => !isset($q['name']) || $z['name'] === $q['name'])), 50);
            })
            ->on('POST', self::REDIRECTS, fn (array $q, ?array $b) => FakeApi::json(201, ['ok' => true, 'data' => self::redirect(['id' => 50, 'hostname' => $b['hostname']])]));
        foreach ($rows as $r) {
            $this->api->on('GET', self::REDIRECTS . '/' . $r['id'], FakeApi::json(200, ['ok' => true, 'data' => $r]))
                ->on('PATCH', self::REDIRECTS . '/' . $r['id'], FakeApi::json(200, ['ok' => true, 'data' => $r]))
                ->on('DELETE', self::REDIRECTS . '/' . $r['id'], FakeApi::json(200, ['ok' => true, 'data' => null]));
        }
    }

    private static function message(string $html): string
    {
        return trim((string) self::dom($html)->evaluate('string(//*[@data-dnsm-message])'));
    }

    // ── ZONE-HEAD-01 ─────────────────────────────────────────────────────────

    /** Every page of a domain has the same tabs, one of them current, and only pages this domain has. */
    public function test_every_page_of_a_domain_has_the_same_tabs(): void
    {
        $tabs = function (string $page): array {
            $x = self::dom($this->get($page));
            return [array_map(static fn ($a) => trim($a->textContent), iterator_to_array($x->query('//nav[contains(@class, "dnsm-tabs")]//a[not(@aria-current)]'))),
                array_map(static fn ($a) => trim($a->textContent), iterator_to_array($x->query('//nav[contains(@class, "dnsm-tabs")]//a[@aria-current="page"]')))];
        };
        $t    = PanelDnsResellerLang::all();
        $all  = ['records' => $t['records'], 'nameservers' => $t['nameservers'], 'email' => $t['email_service'], 'redirects' => $t['redirects'], 'history' => $t['history']];
        $this->withHistory([]);
        $this->withRedirects();
        foreach ($all as $page => $name) $this->assertSame([array_values(array_diff($all, [$name])), [$name]], $tabs($page), $page);

        // Not live yet: no email setup and no redirects, and the band says so.
        \WHMCS\Cache\Store::clear();
        $this->zone['provider_id'] = null;
        $html = $this->get('nameservers');
        $this->assertStringNotContainsString('customAction=email', $html);
        $this->assertStringNotContainsString('customAction=redirects', $html);
        $this->assertStringContainsString('data-s="warn"', $html);
    }

    /** The domain part of a name is dimmed, never lost: together they are still the whole name. */
    public function test_a_name_is_shown_with_its_domain(): void
    {
        $this->records = [['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => 300, 'comment' => null],
            ['id' => 6, 'name' => '@', 'type' => 'A', 'content' => '192.0.2.8', 'ttl' => 300, 'comment' => null],
            ['id' => 7, 'name' => 'a.example.com.b', 'type' => 'A', 'content' => '192.0.2.9', 'ttl' => 300, 'comment' => null]];
        $html = str_replace('<wbr>', '', $this->get('records'));
        $this->assertStringContainsString('<span class="dnsm-host">www</span><span class="dnsm-dim">.example.com</span>', $html);
        $this->assertStringContainsString('<span class="dnsm-host">a.example.com.b</span><span class="dnsm-dim">.example.com</span>', $html);
        $this->assertStringContainsString('<span class="dnsm-host">example.com</span>', $html);
    }

    // ── ON-BEHALF-01 ─────────────────────────────────────────────────────────

    public function test_a_customers_own_changes_say_so_and_nothing_else_does(): void
    {
        $this->records[] = ['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => 300, 'comment' => null];
        $this->api->on('PATCH', self::RECORDS . '/5', FakeApi::json(200, ['ok' => true, 'data' => []]))
            ->on('DELETE', self::RECORDS . '/5', FakeApi::json(200, ['ok' => true, 'data' => null]))
            ->on('POST', self::CHANGES . '/31/undo', FakeApi::json(200, ['ok' => true, 'data' => ['undone' => 31, 'action' => 'delete', 'record' => null]]))
            ->on('POST', '/api/v1/sub-clients/42/sso-token', FakeApi::json(200, ['ok' => true, 'data' => ['login_url' => 'https://x.test/']]));
        $this->withHistory([]);

        $this->post('do-record-create', ['name' => 'a', 'type' => 'A', 'content' => '192.0.2.8', 'ttl' => '3600']);
        $this->post('do-record-update', ['record_id' => '5', 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.9', 'ttl' => '3600']);
        $this->post('do-record-delete', ['record_id' => '5']);
        $this->post('do-undo', ['change_id' => '31']);
        $mail = $this->get('email', ['zone' => '9', 'dnsmail' => 'google']);
        $this->post('do-email', self::form($mail, 'do-email'));
        $this->get('portal');

        $marked = [];
        foreach ($this->api->calls as $c) {
            $write = $c['method'] !== 'GET' && !str_contains($c['path'], 'sso-token');
            $this->assertSame($write, in_array(self::BEHALF, $c['headers'], true), $c['method'] . ' ' . $c['path']);
            if ($write) $marked[] = $c['method'];
        }
        $this->assertGreaterThan(4, count($marked));
        $this->assertContains('PATCH', $marked);
        $this->assertContains('DELETE', $marked);
    }

    public function test_the_header_is_gone_again_after_a_failed_write(): void
    {
        $this->api->on('POST', '/x', static function (): array { throw new \RuntimeException('down'); });
        try { $this->api->customerWrite('POST', '/x'); } catch (\RuntimeException) {}
        $this->api->get('/y');
        $this->assertNotContains(self::BEHALF, end($this->api->calls)['headers']);
    }

    // ── HISTORY-01 ───────────────────────────────────────────────────────────

    public function test_the_history_says_what_changed_and_who_did_it(): void
    {
        $old = ['name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => 300, 'priority' => null];
        $this->withHistory([
            self::change(['id' => 34, 'action' => 'record.updated', 'before' => $old, 'after' => ['content' => '192.0.2.8', 'ttl' => 600] + $old]),
            self::change(['id' => 33, 'made_by' => 'provider', 'name' => '@', 'type' => 'MX', 'after' => ['name' => '@', 'type' => 'MX', 'content' => 'mail.example.com', 'priority' => 10, 'ttl' => 300]]),
            self::change(['id' => 32, 'action' => 'record.deleted', 'made_by' => 'other', 'before' => $old, 'after' => null, 'can_undo' => false, 'undo_blocked' => 'changed_since']),
            self::change(['id' => 31, 'made_by' => 'someone new', 'undo_of' => 7, 'can_undo' => false, 'undo_blocked' => 'a new reason']),
        ]);
        $x    = self::dom($this->get('history'));
        $rows = [];
        foreach ($x->query('//tbody/tr') as $tr) $rows[] = trim((string) preg_replace('/\s+/', ' ', $tr->textContent));

        $this->assertCount(4, $rows);
        $this->assertStringContainsString('By: you', $rows[0]);
        $this->assertStringContainsString('Changed A www.example.com', $rows[0]);
        $this->assertStringContainsString('Before: 192.0.2.7 TTL 300', $rows[0]);
        $this->assertStringContainsString('After: 192.0.2.8 TTL 600', $rows[0]);
        $this->assertStringContainsString('By: our team', $rows[1]);
        $this->assertStringContainsString('Added MX example.com', $rows[1]);
        $this->assertStringContainsString('mail.example.com Priority 10', $rows[1]);
        $this->assertStringContainsString('By: someone else', $rows[2]);
        $this->assertStringContainsString('The record has changed since.', $rows[2]);
        $this->assertStringContainsString('By: someone else', $rows[3]);
        $this->assertStringContainsString('This undid an earlier change.', $rows[3]);
        $this->assertStringNotContainsString('a new reason', $rows[3]);
        $this->assertSame(2, $x->query('//button[normalize-space()="Undo"]')->length, 'only what can be undone');
        $this->assertSame('25', (string) $this->api->callsTo('GET', self::CHANGES)[0]['query']['per_page']);
    }

    public function test_a_long_history_has_pages(): void
    {
        $this->withHistory([self::change()], 60);
        $html = $this->get('history', ['zone' => '9', 'dnspage' => '2']);
        $this->assertStringContainsString('Page 2 of 3', $html);
        $this->assertSame('2', (string) $this->api->callsTo('GET', self::CHANGES)[0]['query']['page']);
        $this->assertSame('2', self::form($html, 'do-undo')['dnspage']);
    }

    public function test_an_undo_is_sent_once_and_comes_back_to_the_history(): void
    {
        $this->withHistory([self::change()]);
        $this->api->on('POST', self::CHANGES . '/31/undo', FakeApi::json(200, ['ok' => true, 'data' => ['undone' => 31, 'action' => 'delete', 'record' => null]]));
        $html = $this->post('do-undo', self::form($this->get('history'), 'do-undo'));

        $this->assertCount(1, $this->api->callsTo('POST', self::CHANGES . '/31/undo'));
        $this->assertCount(1, $this->redirects);
        $this->assertStringContainsString('customAction=history', $this->redirects[0]);
        $this->assertStringContainsString('The change was undone.', self::message($html));
    }

    /** @dataProvider undoAnswers */
    public function test_every_answer_to_an_undo_has_its_own_words(int $status, array $body, string $says, string $not = 'was undone.'): void
    {
        $this->withHistory([self::change()]);
        $this->api->on('POST', self::CHANGES . '/31/undo', FakeApi::json($status, $body + ['ok' => $status < 300, 'error' => 'PanelDNS says no to sub-client 42.', 'code' => $status]));
        $html = $this->post('do-undo', ['change_id' => '31']);
        $text = self::message($html);
        $this->assertStringContainsString($says, $text);
        $this->assertStringNotContainsString('PanelDNS', $text);
        $this->assertStringNotContainsString($not, str_replace('was not undone.', '', $text));
        $this->assertStringContainsString('Changes to example.com', $html, 'the history stays on the screen');
    }

    public static function undoAnswers(): array
    {
        return [
            'waits for approval' => [202, ['data' => ['pending_change_id' => 4]], 'Sent for approval.'],
            'changed since'      => [409, ['reason' => 'changed_since'], 'The record has changed since. Edit it by hand instead.'],
            'undone already'     => [409, ['reason' => 'already_undone'], 'It has been undone already.'],
            'not undoable'       => [409, ['reason' => 'not_undoable'], 'This kind of change cannot be undone here.'],
            'undo pending'       => [409, ['reason' => 'undo_pending'], 'Undoing it is waiting for approval already.'],
            'a new reason'       => [409, ['reason' => 'moon_phase'], 'The change was not undone.'],
            'refused'            => [403, [], 'The change was not undone.'],
            'locked'             => [403, ['error' => 'This record is protected.'], 'locked'],
            'gone'               => [404, [], 'We could not find that'],
            'secondary'          => [422, ['error' => 'This is a secondary zone: its records come from the primary server.'], 'copied from another DNS server'],
            'queue full'         => [429, ['error' => 'Too many pending changes queued for this zone.'], 'Too many changes to this domain are waiting for approval.'],
            'dns server'         => [502, ['error' => 'PowerDNS 10.0.0.4 refused'], 'The change was not undone.', '10.0.0.4'],
        ];
    }

    public function test_an_undo_needs_the_security_code_and_the_customers_own_zone(): void
    {
        $this->withHistory([self::change()]);
        $this->post('do-undo', ['change_id' => '31', 'csrf' => 'wrong']);
        $this->post('do-undo', ['change_id' => '31', 'zone_id' => '8']);
        $this->post('do-undo', ['change_id' => '31/../../8']);
        $this->post('do-undo', ['change_id' => '']);
        $this->assertSame([], $this->changes());
    }

    public function test_another_customers_history_is_not_read(): void
    {
        $html = $this->get('history', ['zone' => '8']);
        $this->assertSame([], $this->api->callsTo('GET', '/api/v1/zones/8/changes'));
        $this->assertStringNotContainsString('victim.com', $html);
    }

    public function test_an_older_paneldns_shows_none_of_it_and_no_error(): void
    {
        $asked = fn (): array => array_values(array_filter(array_column($this->api->calls, 'path'), static fn ($p) => preg_match('~/(changes|url-redirects|expiry|query-logs)~', $p) === 1));
        $this->get('records');
        $this->assertCount(4, $asked());
        $this->api->calls = [];
        $this->get('records');
        $this->assertSame([], $asked(), 'the answer "not here" is remembered');

        foreach (['records', 'history', 'redirects'] as $page) { // the last two: an old bookmark
            $html = $this->get($page);
            $this->assertSame('', self::message($html), $page);
            $this->assertStringContainsString('Add a record', $html);
            $this->assertStringNotContainsString('Change history', $html);
            $this->assertStringNotContainsString('Web redirects', $html);
            $this->assertStringNotContainsString('The security certificate of', $html);
            $this->assertStringNotContainsString('DNS lookups', $html);
        }
    }

    public function test_a_busy_paneldns_is_not_taken_for_an_older_one(): void
    {
        $up = false;
        $this->api->on('GET', self::CHANGES, function () use (&$up) { return $up ? self::listing([], 1) : FakeApi::json(502, 'gateway'); });
        $this->assertStringNotContainsString('Change history', $this->get('records'));
        $asked = count($this->api->callsTo('GET', self::CHANGES));
        $this->get('records');
        $this->assertCount($asked, $this->api->callsTo('GET', self::CHANGES), 'not asked on every page while it is down');
        $up = true;
        \WHMCS\Cache\Store::clear(); // a minute later
        $this->assertStringContainsString('Change history', $this->get('records'));
    }

    /** A page that opened is in its own tabs, and what it learned saves the next page a call. */
    public function test_a_page_that_opened_keeps_its_own_tab(): void
    {
        $this->withHistory([]);
        $this->withRedirects();
        foreach (['history' => self::CHANGES, 'redirects' => self::REDIRECTS] as $page => $path) {
            \WHMCS\Cache\Store::clear();
            $this->get($page);
            $calls = count($this->api->callsTo('GET', $path));
            $this->assertStringContainsString('customAction=' . $page, $this->get('nameservers'));
            $this->assertCount($calls, $this->api->callsTo('GET', $path), $page);
        }
        \WHMCS\Cache\Store::clear();
        $this->api->on('GET', self::CHANGES, FakeApi::json(502, 'gateway'));
        $this->assertSame(1, self::dom($this->get('history'))->query('//nav[contains(@class, "dnsm-tabs")]//a[@aria-current="page"]')->length);
    }

    // ── PHONE-FIRST-01 ───────────────────────────────────────────────────────

    /** On a phone the notices above the records are one line each; nothing they say is lost. */
    public function test_the_notices_above_the_records_have_a_short_line_that_opens(): void
    {
        $certs = [self::cert('soon.example.com', 6)];
        $this->api->on('GET', '/api/v1/zones/9/expiry', function () use (&$certs) { return FakeApi::json(200, ['ok' => true, 'meta' => ['certificates' => true], 'data' => $certs]); });
        $lines = function (): array {
            $x = self::dom($this->get('records'));
            $this->assertSame(0, $x->query('//section[contains(@class, "dnsm-add")]//details[contains(@class, "dnsm-line")]')->length, 'above the records');
            $out = [];
            foreach ($x->query('//details[contains(@class, "dnsm-line") and not(@open)]') as $d) $out[trim($x->evaluate('string(summary)', $d))] = trim((string) preg_replace('/\s+/', ' ', $d->textContent));
            return $out;
        };

        $shown = $lines();
        $this->assertCount(2, $shown);
        $this->assertStringContainsString('These records work once your domain has these nameservers:', $shown['Works once your domain points here']);
        $this->assertStringContainsString('Change or check the nameservers', $shown['Works once your domain points here']);
        unset($shown['Works once your domain points here']);
        $this->assertMatchesRegularExpression('/^Certificate ends on \d{4}-\d\d-\d\d$/', (string) key($shown));
        $this->assertStringContainsString('certificate of soon.example.com ends on', (string) current($shown));

        \WHMCS\Cache\Store::clear();
        $certs = [self::cert('fine.example.com', 80), self::cert('over.example.com', -2), self::cert('wrong.example.com', 80, 'mismatch')];
        $shown = $lines();
        $this->assertStringContainsString('over.example.com ended on', $shown['2 certificates need attention']);
        $this->assertStringContainsString('wrong.example.com is for another address', $shown['2 certificates need attention']);
        $this->assertStringNotContainsString('fine.example.com', $shown['2 certificates need attention']);

        \WHMCS\Cache\Store::clear();
        $certs = [self::cert('fine.example.com', 80)];
        $this->assertCount(1, $lines(), 'nothing is wrong with the certificate');
    }

    /** Every button in the band is also behind More, which a phone shows instead. */
    public function test_more_holds_the_same_links_as_the_band(): void
    {
        $x     = self::dom($this->get('records'));
        $links = static fn (string $box): array => array_map(static fn ($a) => $a->getAttribute('href') . ' ' . trim($a->textContent), iterator_to_array($x->query($box . '//a')));
        $band  = $links('//div[contains(@class, "dnsm-hero")]/div[contains(@class, "dnsm-actions") and contains(@class, "dnsm-desk")]');
        $this->assertCount(3, $band);
        $this->assertSame($band, $links('//details[contains(@class, "dnsm-more") and contains(@class, "dnsm-phone")]'));
    }

    /** Edit opens at the form; when the record cannot be edited, at the message that says why. */
    public function test_edit_leads_to_the_form_or_to_the_reason(): void
    {
        $this->records = [['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => 300, 'comment' => null]];
        $this->assertStringContainsString('edit=5#dnsm-edit"', $this->get('records'));
        $place = fn (string $id): array => array_map(static fn ($e) => $e->nodeName, iterator_to_array(self::dom($this->get('records', ['zone' => '9', 'edit' => $id]))->query('//*[@id="dnsm-edit"]')));
        $this->assertSame(['summary'], $place('5'));
        $this->assertSame(['div'], $place('99'));
    }

    // ── QUEUE-FULL-01 ────────────────────────────────────────────────────────

    public function test_a_full_approval_queue_is_not_a_rate_limit(): void
    {
        $this->api->on('POST', self::RECORDS, FakeApi::json(429, ['ok' => false, 'error' => 'Too many pending changes queued for this zone.', 'code' => 429]));
        $html = $this->post('do-record-create', ['name' => 'a', 'type' => 'A', 'content' => '192.0.2.8', 'ttl' => '3600']);
        $this->assertStringContainsString('Too many changes to this domain are waiting for approval.', self::message($html));
        $this->assertSame(200, $this->api->get('/api/v1/zones')['status'], 'nothing else is held up');

        $this->api->on('POST', self::RECORDS, FakeApi::json(429, ['ok' => false, 'error' => 'Too Many Attempts.', 'code' => 429]));
        $this->post('do-record-create', ['name' => 'a', 'type' => 'A', 'content' => '192.0.2.8', 'ttl' => '3600']);
        $this->assertSame(429, $this->api->get('/api/v1/zones')['status'], 'a real rate limit does hold up the next call');
    }

    // ── REDIRECTS-01 ─────────────────────────────────────────────────────────

    public function test_only_this_zones_redirects_are_shown(): void
    {
        $this->withRedirects([
            self::redirect(['status' => ['ok' => true]]),
            self::redirect(['id' => 22, 'hostname' => 'old.example.com', 'status' => ['ok' => false, 'checks' => [['text' => 'pd-verify-abc missing']]]]),
            self::redirect(['id' => 23, 'hostname' => 'off.example.com', 'enabled' => false]),
            self::redirect(['id' => 24, 'hostname' => 'www.victim.com', 'zone_id' => 8]),
            self::redirect(['id' => 25, 'hostname' => 'nowhere.test', 'zone_id' => null]),
        ]);
        $html = $this->get('redirects');
        $this->assertSame('9', (string) $this->api->callsTo('GET', self::REDIRECTS)[0]['query']['zone_id']);
        $this->assertSame(3, self::dom($html)->query('//tbody/tr')->length);
        foreach (['victim.com', 'nowhere.test', 'pd-verify-abc', '203.0.113.77'] as $hidden) $this->assertStringNotContainsString($hidden, $html);
        foreach (['> Working<', '> Not working yet<', '> Off<'] as $state) $this->assertStringContainsString(substr($state, 2), $html);
    }

    public function test_a_redirect_is_added_with_its_zone(): void
    {
        $this->withRedirects();
        $form = self::form($this->get('redirects'), 'do-redirect-create');
        $html = $this->post('do-redirect-create', ['name' => ' WWW ', 'target' => 'www.example.net/shop', 'code' => '302', 'keep_path' => '1'] + $form);

        $this->assertSame([[
            'target_url' => 'https://www.example.net/shop', 'status_code' => 302, 'keep_path' => true, 'keep_query' => false,
            'hostname' => 'www.example.com', 'mode' => 'redirect', 'enabled' => true, 'manage_records' => true, 'zone_id' => 9,
        ]], $this->sent('POST', self::REDIRECTS));
        $this->assertStringContainsString('customAction=redirects', $this->redirects[0] ?? '');
        $this->assertStringContainsString('The redirect of www.example.com was added.', self::message($html));
    }

    /** @dataProvider badRedirects */
    public function test_a_redirect_that_cannot_work_is_not_sent(string $name, string $target, string $says): void
    {
        $this->withRedirects([self::redirect()]);
        $html = $this->post('do-redirect-create', ['name' => $name, 'target' => $target, 'code' => '301']);
        $this->assertSame([], $this->changes());
        $this->assertStringContainsString($says, self::message($html));
        $this->assertSame((string) preg_replace('/\s+/', ' ', $target), self::form($html, 'do-redirect-create')['target'], 'what was typed is still there');
    }

    public static function badRedirects(): array
    {
        $ok = 'https://www.example.net/';
        return [
            'a zone of another customer' => ['shop', $ok, 'not available here'],
            'below such a zone'          => ['www.shop', $ok, 'not available here'],
            'there already'              => ['www', $ok, 'already a redirect for www.example.com'],
            'a name with a space'        => ['a b', $ok, 'name'],
            'a path in the name'         => ['www/x', $ok, 'name'],
            'an address list'            => ['a?zone_id=8', $ok, 'name'],
            'no target'                  => ['a', '', 'Enter where visitors should go.'],
            'javascript'                 => ['a', 'javascript:alert(1)', 'full web address'],
            'another protocol'           => ['a', 'ftp://files.example.net/', 'full web address'],
            'a login in it'              => ['a', 'https://bank.test@evil.test/', 'full web address'],
            'a line break'               => ['a', "https://x.test/\r\nSet-Cookie:a", 'full web address'],
            'no real host'               => ['a', 'https://localhost/', 'full web address'],
            'itself'                     => ['a', 'http://A.example.com/x', 'its own address'],
        ];
    }

    public function test_a_failed_zone_check_adds_nothing(): void
    {
        $this->withRedirects();
        $this->api->on('GET', '/api/v1/zones', FakeApi::json(502, 'gateway'));
        $this->post('do-redirect-create', ['name' => 'www', 'target' => 'https://www.example.net/', 'code' => '301']);
        $this->assertSame([], $this->changes());
    }

    /** An older PanelDNS ignores zone_id on a create and picks the zone itself. */
    public function test_a_redirect_that_ends_up_in_another_zone_is_taken_back(): void
    {
        $this->withRedirects();
        $this->api->on('POST', self::REDIRECTS, FakeApi::json(201, ['ok' => true, 'data' => self::redirect(['id' => 50, 'zone_id' => 8])]))
            ->on('DELETE', self::REDIRECTS . '/50', FakeApi::json(200, ['ok' => true, 'data' => null]));
        $html = $this->post('do-redirect-create', ['name' => 'www', 'target' => 'https://www.example.net/', 'code' => '301']);
        $this->assertCount(1, $this->api->callsTo('DELETE', self::REDIRECTS . '/50'));
        $this->assertStringContainsString('The redirect was not saved.', self::message($html));
        $this->assertStringContainsString('was deleted again', (string) json_encode($GLOBALS['__activity_log']));
        $this->assertSame([], $this->redirects);
    }

    public function test_a_redirect_is_changed_and_deleted_with_its_zone(): void
    {
        $this->withRedirects([self::redirect(['status_code' => 308])]);
        $html = $this->get('redirects', ['zone' => '9', 'edit' => '21']);
        $form = self::form($html, 'do-redirect-update');
        $this->assertSame('308', $form['code'], 'a kind the form does not offer is kept');
        unset($form['enabled']);
        $this->post('do-redirect-update', ['target' => 'https://new.example.net/'] + $form);
        $this->assertSame([['target_url' => 'https://new.example.net/', 'status_code' => 308, 'keep_path' => false, 'keep_query' => false, 'enabled' => false, 'zone_id' => 9]],
            $this->sent('PATCH', self::REDIRECTS . '/21'));

        $ask = $this->get('redirect-delete', ['zone' => '9', 'redirect' => '21']);
        $this->assertStringContainsString('Its address records are deleted too', $ask);
        $this->post('do-redirect-delete', self::form($ask, 'do-redirect-delete'));
        $del = $this->api->callsTo('DELETE', self::REDIRECTS . '/21');
        $this->assertCount(1, $del);
        $this->assertSame('9', $del[0]['query']['zone_id']);
    }

    /**
     * PanelDNS answers with it, whatever zone_id says.
     *
     * @dataProvider foreignRedirects
     */
    public function test_a_redirect_of_another_zone_is_never_changed(array $row): void
    {
        $this->withRedirects();
        foreach (['GET', 'PATCH', 'DELETE'] as $m) $this->api->on($m, self::REDIRECTS . '/24', FakeApi::json(200, ['ok' => true, 'data' => $row]));
        $html  = $this->post('do-redirect-update', ['redirect_id' => '24', 'target' => 'https://evil.test/', 'code' => '301', 'enabled' => '1']);
        $html .= $this->post('do-redirect-delete', ['redirect_id' => '24']);
        $html .= $this->get('redirect-delete', ['zone' => '9', 'redirect' => '24']);
        $html .= $this->post('do-redirect-delete', ['redirect_id' => '24', 'zone_id' => '8']);
        $this->assertSame([], $this->changes());
        $this->assertStringNotContainsString('victim', $html);
    }

    public static function foreignRedirects(): array
    {
        $r = self::redirect(['id' => 24, 'hostname' => 'www.victim.com', 'zone_id' => 8]);
        return ['another zone' => [$r], 'no zone' => [['zone_id' => null] + $r], 'an odd zone' => [['zone_id' => '9x'] + $r], 'another id' => [['id' => 25, 'zone_id' => 9] + $r]];
    }

    public function test_a_change_without_its_redirect_does_not_become_a_new_one(): void
    {
        $this->withRedirects();
        $this->post('do-redirect-update', ['redirect_id' => '', 'name' => 'a', 'target' => 'https://x.test/', 'code' => '301']);
        $this->assertSame([], $this->changes());
    }

    public function test_a_page_for_an_unfinished_site_can_only_be_switched(): void
    {
        $this->withRedirects([self::redirect(['mode' => 'parked', 'target_url' => null])]);
        $form = self::form($this->get('redirects', ['zone' => '9', 'edit' => '21']), 'do-redirect-update');
        $this->assertArrayNotHasKey('target', $form);
        unset($form['enabled']);
        $this->post('do-redirect-update', $form);
        $this->assertSame([['enabled' => false, 'zone_id' => 9]], $this->sent('PATCH', self::REDIRECTS . '/21'));
    }

    /** @dataProvider redirectRefusals */
    public function test_a_refused_redirect_has_our_own_words(int $status, array $body, string $says): void
    {
        $this->withRedirects();
        $this->api->on('POST', self::REDIRECTS, FakeApi::json($status, $body + ['ok' => false, 'error' => 'www.victim.com on 203.0.113.77 (pd-verify-abc).', 'code' => $status]));
        $text = self::message($this->post('do-redirect-create', ['name' => 'www', 'target' => 'https://www.example.net/', 'code' => '301']));
        $this->assertStringContainsString($says, $text);
        foreach (['victim', '203.0.113', 'pd-verify'] as $hidden) $this->assertStringNotContainsString($hidden, $text);
        $this->assertStringContainsString('pd-verify-abc', (string) json_encode($GLOBALS['__module_log']), 'staff find the reason in the module log');
    }

    public static function redirectRefusals(): array
    {
        return [
            'approvals on' => [403, ['reason' => 'approval_required'], 'need approval'],
            'not in zone'  => [422, ['reason' => 'hostname_not_in_zone'], 'not available here'],
            'refused'      => [422, [], 'This address cannot be used'],
            'plan lost it' => [404, [], 'not available right now'],
        ];
    }

    public function test_warnings_of_a_saved_redirect_are_for_staff(): void
    {
        $this->withRedirects();
        $this->api->on('POST', self::REDIRECTS, FakeApi::json(201, ['ok' => true, 'data' => self::redirect(['id' => 50]), 'warnings' => ['203.0.113.77 refused the TXT record']]));
        $flash = self::message($this->post('do-redirect-create', ['name' => 'www', 'target' => 'https://www.example.net/', 'code' => '301']));
        $this->assertStringContainsString('part of it needs attention', $flash);
        $this->assertStringNotContainsString('203.0.113.77', $flash);
        $this->assertStringContainsString('refused the TXT record', (string) json_encode($GLOBALS['__activity_log']));
    }

    // ── ZONE-INFO-01 ─────────────────────────────────────────────────────────

    private static function cert(string $host, int $days, string $status = 'ok', array $with = []): array
    {
        return $with + ['zone_id' => 9, 'kind' => 'certificate', 'host' => $host, 'status' => $status, 'days_left' => $days, 'expires_at' => gmdate('c', time() + $days * 86400 + 60)];
    }

    public function test_certificates_and_lookups_are_shown_once_a_quarter_of_an_hour(): void
    {
        $this->api->on('GET', '/api/v1/zones/9/expiry', FakeApi::json(200, ['ok' => true, 'meta' => ['certificates' => true], 'data' => [
            self::cert('fine.example.com', 80), self::cert('soon.example.com', 6), self::cert('over.example.com', -2), self::cert('wrong.example.com', 80, 'mismatch'),
            self::cert('unknown.example.com', 5, 'error'), self::cert('other.victim.com', 5, 'ok', ['zone_id' => 8]), ['kind' => 'registration'] + self::cert('example.com', 5),
        ]]))->on('GET', '/api/v1/zones/9/query-logs/summary', FakeApi::json(200, ['ok' => true, 'data' => ['per_minute' => ['totals' => ['queries' => 12345]]]]));

        $text = self::dom($this->get('records'))->document->textContent;
        $this->assertMatchesRegularExpression('/over\.example\.com ended on .*soon\.example\.com ends on .*wrong\.example\.com is for another address.*fine\.example\.com is valid until/s', $text);
        foreach (['unknown.example.com', 'victim', 'certificate of example.com'] as $quiet) $this->assertStringNotContainsString($quiet, $text);
        $this->assertStringContainsString('DNS lookups in the last 24 hours: 12,345.', $text);

        $this->get('records');
        $this->assertCount(1, $this->api->callsTo('GET', '/api/v1/zones/9/expiry'));
        $this->assertCount(1, $this->api->callsTo('GET', '/api/v1/zones/9/query-logs/summary'));
    }

    public function test_nothing_is_said_where_paneldns_does_not_know(): void
    {
        $this->api->on('GET', '/api/v1/zones/9/expiry', FakeApi::json(200, ['ok' => true, 'meta' => ['certificates' => false], 'data' => [self::cert('soon.example.com', 6)]]))
            ->on('GET', '/api/v1/zones/9/query-logs/summary', FakeApi::json(200, ['ok' => true, 'data' => ['per_minute' => ['totals' => []]]]));
        $html = $this->get('records');
        $this->assertStringNotContainsString('The security certificate of', $html);
        $this->assertStringNotContainsString('DNS lookups', $html, 'no number is not 0');

        \WHMCS\Cache\Store::clear();
        $this->api->on('GET', '/api/v1/zones/9/query-logs/summary', FakeApi::json(403, ['ok' => false, 'error' => 'off', 'reason' => 'query_logs_off']))
            ->on('GET', '/api/v1/zones/9/expiry', FakeApi::json(502, 'gateway'));
        $html = $this->get('records');
        $this->assertSame('', self::message($html));
        $this->assertStringNotContainsString('DNS lookups', $html);
    }

    public function test_a_zone_that_is_not_live_is_not_asked_about(): void
    {
        $this->zone['provider_id'] = null;
        $this->withRedirects();
        $html = $this->get('records');
        $this->assertStringNotContainsString('Web redirects', $html);
        $this->assertSame([], $this->api->callsTo('GET', '/api/v1/zones/9/expiry'));
    }

    // ── ZONE-LINK-01 ─────────────────────────────────────────────────────────

    public function test_the_link_opens_this_domain_in_the_control_panel(): void
    {
        $this->api->on('POST', '/api/v1/sub-clients/42/sso-token', FakeApi::json(200, ['ok' => true, 'data' => ['login_url' => 'https://dns.acme.test/sso?token=a&zone=9']]));
        $x    = self::dom($this->get('records'));
        $this->assertSame([], $this->sent('POST', '/api/v1/sub-clients/42/sso-token'), 'made when it is clicked');
        $link = $x->query('//a[normalize-space()="Open in DNS control panel"]')->item(0);
        $this->assertStringContainsString('customAction=portal&zone=9', $link->getAttribute('href'));

        $html = $this->get('portal');
        $this->assertSame([['zone_id' => 9]], $this->sent('POST', '/api/v1/sub-clients/42/sso-token'));
        $this->assertSame('https://dns.acme.test/sso?token=a&zone=9', self::dom($html)->query('//a[@rel="noreferrer"]')->item(0)->getAttribute('href'));
    }

    public function test_every_page_has_the_way_to_the_control_panel(): void
    {
        foreach (glob(__DIR__ . '/../modules/servers/paneldnsreseller/templates/client/*.tpl') as $file) {
            $name = basename($file, '.tpl');
            if (in_array($name, ['overview', 'sso-redirect'], true)) continue; // its main button; the way itself
            $this->assertMatchesRegularExpression('/<li class="dnsm-last"><a href="[^"]*customAction=(portal&amp;zone=|sso)/', (string) file_get_contents($file), $name);
        }
        $this->assertStringContainsString('customAction=sso', $this->get('zones'));
        $this->assertStringContainsString('customAction=portal&amp;zone=9', $this->get('zone-import'));
        $this->assertStringContainsString('customAction=portal&amp;zone=9', $this->get('zone-delete'));
    }

    public function test_no_link_for_another_customers_domain_and_a_failure_stays_on_the_page(): void
    {
        $this->get('portal', ['zone' => '8']);
        $this->get('portal', []);
        $this->assertSame([], $this->changes());

        $this->api->on('POST', '/api/v1/sub-clients/42/sso-token', FakeApi::json(422, ['ok' => false, 'error' => 'x', 'reason' => 'zone_not_of_sub_client']));
        $html = $this->get('portal');
        $this->assertNotSame('', self::message($html));
        $this->assertStringContainsString('Add a record', $html);
    }

    /** The button on the service itself still opens the control panel without a domain. */
    public function test_a_plain_sign_in_link_names_no_zone(): void
    {
        $this->api->mintSubClientSsoToken(42);
        $this->assertSame([[]], $this->sent('POST', '/api/v1/sub-clients/42/sso-token'));
    }
}
