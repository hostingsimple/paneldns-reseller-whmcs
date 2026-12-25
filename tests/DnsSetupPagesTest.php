<?php

use WHMCS\Authentication\CurrentUser;

/**
 * SCAN-01, EMAIL-SETUP-01, NS-CHANGE-01 (v1.10.0): copy a domain's records, set up its
 * email, and change its nameservers.
 *
 * @covers \PanelDnsResellerLookup
 * @covers \PanelDnsResellerEmailSetup
 * @covers \PanelDnsEmbeddedDnsManager
 */
final class DnsSetupPagesTest extends DnsPageCase
{
    // ── Copy records ─────────────────────────────────────────────────────────

    private function live(): void
    {
        $this->dns = [
            'example.com A'      => [['type' => 'A', 'ip' => '198.51.100.1', 'ttl' => 5]],
            'example.com MX'     => [['type' => 'MX', 'pri' => 10, 'target' => 'Mx1.example.com']],
            'example.com TXT'    => [['type' => 'TXT', 'txt' => 'v=spf1 mx ~all'], ['type' => 'TXT', 'txt' => 'site-code="1"']],
            'example.com CAA'    => [['type' => 'CAA', 'flags' => 0, 'tag' => 'issue', 'value' => 'letsencrypt.org']],
            'www.example.com CNAME' => [['type' => 'CNAME', 'target' => 'example.com']],
            'mx1.example.com A'  => [['type' => 'A', 'ip' => '198.51.100.2']],
            '_dmarc.example.com TXT' => [['type' => 'TXT', 'txt' => 'v=DMARC1; p=none']],
            '_sip._tls.example.com SRV' => [['type' => 'SRV', 'pri' => 100, 'weight' => 1, 'port' => 443, 'target' => 'sip.example.net']],
        ];
    }

    private function look(): string
    {
        $this->post('do-scan');
        $this->assertSame(['clientarea.php?action=productdetails&id=500&customAction=scan&zone=9#dns-manager'], $this->redirects);
        return $this->get('scan');
    }

    public function test_the_found_records_are_shown_first_and_only_the_ticked_ones_are_added(): void
    {
        $this->live();
        $html = $this->look();
        $this->assertSame([], $this->changes(), 'looking adds nothing');
        $this->assertStringContainsString('We cannot find every record', $html);
        foreach ($this->asked as $q) $this->assertMatchesRegularExpression('/(^|\.)example\.com [A-Z]+$/', $q, "only names of the customer's own domain");
        $this->assertNotContains('example.com NS', $this->asked);
        $this->assertNotContains('example.com SOA', $this->asked);

        $form = self::form($html, 'do-scan-add');
        $this->assertCount(9, $form['pick'], 'the mail server the MX names was found too');
        array_pop($form['pick']);
        $next = $this->post('do-scan-add', $form); // the page the redirect goes to
        $this->assertCount(8, $this->sent());
        $this->assertContains(['name' => 'www', 'type' => 'CNAME', 'content' => 'example.com', 'ttl' => 3600], $this->sent());
        $this->assertContains(['name' => '@', 'type' => 'MX', 'content' => 'mx1.example.com', 'ttl' => 3600, 'priority' => 10], $this->sent());
        $this->assertContains(['name' => '@', 'type' => 'CAA', 'content' => '0 issue "letsencrypt.org"', 'ttl' => 3600], $this->sent());
        $this->assertStringContainsString('customAction=records&zone=9', $this->redirects[0]);
        $this->assertStringContainsString('8 records were added.', $next);
        $this->assertCount(1, self::form($this->get('scan'), 'do-scan-add')['pick'], 'the rest is still there');
    }

    /** @dataProvider injectedProvider */
    public function test_a_row_that_was_not_found_cannot_be_added(array $extra): void
    {
        $this->live();
        $good = self::form($this->look(), 'do-scan-add')['pick'];
        $html = $this->post('do-scan-add', array_merge_recursive(['pick' => $good], $extra));
        $this->assertStringContainsString('Nothing was added', $html);
        $this->assertSame([], $this->changes());
    }

    public static function injectedProvider(): array
    {
        return [
            'an unknown id' => [['pick' => ['0123456789abcdef']]],
            'a record'      => [['pick' => ['{"name":"@","type":"A","content":"203.0.113.66"}']]],
            'an array'      => [['pick' => [['name' => '@', 'type' => 'NS', 'content' => 'evil.test']]]],
        ];
    }

    public function test_other_fields_in_the_form_do_not_change_a_found_record(): void
    {
        $this->live();
        $pick = self::form($this->look(), 'do-scan-add')['pick'];
        $this->post('do-scan-add', ['pick' => [$pick[0]], 'content' => '203.0.113.66', 'name' => 'evil', 'type' => 'NS']);
        $this->assertSame([['name' => '@', 'type' => 'A', 'content' => '198.51.100.1', 'ttl' => 3600]], $this->sent());
    }

    public function test_a_list_is_only_good_for_its_own_domain_and_for_a_while(): void
    {
        $this->live();
        $pick = self::form($this->look(), 'do-scan-add')['pick'];
        $this->assertStringContainsString('could not find that', $this->post('do-scan-add', ['zone_id' => '8', 'pick' => $pick]));

        $_SESSION['paneldns_scan_500_9']['at'] -= 1801;
        $this->assertStringContainsString('out of date', $this->post('do-scan-add', ['pick' => $pick]));
        unset($_SESSION['paneldns_scan_500_9']);
        $this->assertStringContainsString('out of date', $this->post('do-scan-add', ['pick' => $pick]));
        $this->assertSame([], $this->changes());
    }

    public function test_what_is_here_already_or_would_clash_is_not_ticked(): void
    {
        $this->live();
        array_push($this->records,
            ['id' => 2, 'name' => 'example.com.', 'type' => 'A', 'content' => '192.0.2.9'],
            ['id' => 3, 'name' => '@', 'type' => 'TXT', 'content' => '"v=spf1 -all"'],
            ['id' => 4, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.9'],
            ['id' => 5, 'name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=reject'],
            ['id' => 6, 'name' => 'mx1', 'type' => 'A', 'content' => '198.51.100.2'],
        );
        $html = $this->look();
        foreach (['Tick this only if you want both', 'only one is allowed', 'This name has another record here (A 192.0.2.9)', 'DMARC record here already', 'Already here.'] as $why) {
            $this->assertStringContainsString($why, $html);
        }
        $ids = [];
        foreach ($_SESSION['paneldns_scan_500_9']['rows'] as $r) $ids["{$r['name']} {$r['type']} {$r['content']}"] = substr(sha1((string) json_encode([$r['name'], $r['type'], $r['content'], $r['priority']])), 0, 16);
        $ticked = self::form($html, 'do-scan-add')['pick'];
        $this->assertNotContains($ids['@ A 198.51.100.1'], $ticked);

        // A form that ticks them all the same: refused here, whatever the page showed.
        $html = $this->post('do-scan-add', ['pick' => [$ids['@ TXT v=spf1 mx ~all'], $ids['www CNAME example.com'], $ids['_dmarc TXT v=DMARC1; p=none']]]);
        $this->assertSame([], $this->changes(), 'never a second SPF record');
        $this->assertStringContainsString('0 records were added. Not added:', $html);
    }

    public function test_two_spf_records_out_there_do_not_become_two_here(): void
    {
        $this->dns = ['example.com TXT' => [['type' => 'TXT', 'txt' => 'v=spf1 a -all'], ['type' => 'TXT', 'txt' => 'v=spf1 mx -all']]];
        $html = $this->post('do-scan-add', ['pick' => self::form($this->look(), 'do-scan-add')['pick']]);
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('only one is allowed', $html);
    }

    public function test_a_star_record_does_not_make_every_name_a_record(): void
    {
        PanelDnsResellerLookup::$resolver = static fn (string $name, string $type) => $type === 'A' && $name !== 'example.com' ? [['type' => 'A', 'ip' => $name === 'www.example.com' ? '198.51.100.7' : '198.51.100.1']] : [];
        $rows = PanelDnsResellerLookup::scan('example.com')['rows'];
        $this->assertSame([['*', '198.51.100.1'], ['www', '198.51.100.7']], array_map(static fn ($r) => [$r['name'], $r['content']], $rows));
    }

    /** @return list<string> "name TYPE content" of what a lookup of example.com finds, sorted */
    private static function found(\Closure $resolver): array
    {
        PanelDnsResellerLookup::$resolver = $resolver;
        $rows = array_map(static fn (array $r) => "{$r['name']} {$r['type']} {$r['content']}", PanelDnsResellerLookup::scan('example.com')['rows']);
        sort($rows);
        return $rows;
    }

    public function test_a_star_cname_is_copied_once_and_not_for_the_email_names(): void
    {
        $this->assertSame(['* CNAME host.example.net'], self::found(static fn (string $name, string $type) =>
            $type === 'CNAME' && $name !== 'example.com' ? [['type' => 'CNAME', 'target' => 'host.example.net']] : []));
    }

    public function test_a_star_text_is_copied_once_and_a_text_of_its_own_is_still_found(): void
    {
        $this->assertSame(['* TXT v=spf1 -all', '_dmarc TXT v=DMARC1; p=none'], self::found(static fn (string $name, string $type) =>
            $type === 'TXT' && $name !== 'example.com' ? [['type' => 'TXT', 'txt' => $name === '_dmarc.example.com' ? 'v=DMARC1; p=none' : 'v=spf1 -all']] : []));
    }

    public function test_a_star_with_several_addresses_is_recognised_in_any_order(): void
    {
        $turn = 0;
        $this->assertSame(['* A 198.51.100.1', '* A 198.51.100.2'], self::found(static function (string $name, string $type) use (&$turn) {
            $two = [['type' => 'A', 'ip' => '198.51.100.1'], ['type' => 'A', 'ip' => '198.51.100.2']];
            return $type === 'A' && $name !== 'example.com' ? ($turn++ % 2 ? array_reverse($two) : $two) : [];
        }));
    }

    public function test_the_lookup_stops_in_time_and_when_nobody_answers(): void
    {
        $now = 0.0;
        PanelDnsResellerLookup::$clock = static function () use (&$now) { return $now; };
        PanelDnsResellerLookup::$resolver = function (string $n, string $t) use (&$now) { $this->asked[] = $n; $now += 1.0; return []; };
        $scan = PanelDnsResellerLookup::scan('example.com');
        $this->assertCount(8, $this->asked, 'eight seconds, then no new question');
        $this->assertFalse($scan['complete']);

        $this->asked = [];
        PanelDnsResellerLookup::$resolver = function (string $n) { $this->asked[] = $n; return false; };
        $scan = PanelDnsResellerLookup::scan('example.com');
        $this->assertCount(PanelDnsResellerLookup::MAX_FAILURES, $this->asked);
        $this->assertFalse($scan['answered']);

        $many = [];
        for ($i = 0; $i < 80; $i++) $many[] = ['type' => 'TXT', 'txt' => "t{$i}"];
        PanelDnsResellerLookup::$resolver = static fn (string $n, string $t) => $t === 'TXT' && $n === 'example.com' ? $many : [];
        $scan = PanelDnsResellerLookup::scan('example.com');
        $this->assertCount(PanelDnsResellerLookup::MAX_ROWS, $scan['rows']);
        $this->assertFalse($scan['complete'], 'and the page says that more may be missing');
    }

    public function test_the_same_domain_is_not_looked_up_twice_in_a_row(): void
    {
        $this->live();
        $this->look();
        $n = count($this->asked);
        $this->look();
        $this->assertCount($n, $this->asked);
    }

    public function test_copying_stops_when_panel_dns_refuses_everything(): void
    {
        $this->live();
        $pick = self::form($this->look(), 'do-scan-add')['pick'];
        $this->api->on('POST', self::RECORDS, FakeApi::json(500, ['ok' => false, 'error' => 'SQLSTATE at db-host']));
        $html = $this->post('do-scan-add', ['pick' => $pick]);
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('8 not tried yet', $html);
        $this->assertStringNotContainsString('SQLSTATE', $html);
    }

    public function test_one_press_adds_twenty_records_at_most_and_the_next_press_the_rest(): void
    {
        $this->dns = ['example.com TXT' => array_map(static fn (int $i) => ['type' => 'TXT', 'txt' => "text-{$i}"], range(1, 45))];
        $form = self::form($this->look(), 'do-scan-add');
        $this->assertCount(45, $form['pick']);
        foreach ([[20, 25], [40, 5]] as [$sent, $left]) {
            $html = $this->post('do-scan-add', $form);
            $this->assertCount($sent, $this->sent());
            $this->assertStringContainsString("{$left} not tried yet", $html);
            $form = self::form($html, 'do-scan-add');
            $this->assertCount($left, $form['pick'], 'the rest is still ticked');
        }
        $this->post('do-scan-add', $form);
        $this->assertCount(45, array_unique(array_column($this->sent(), 'content')));
    }

    // ── Email setup ──────────────────────────────────────────────────────────

    private const MS = 'example-com.mail.protection.outlook.com';

    private function applyEmail(array $query, array $more = []): string
    {
        $html = $this->get('email', $query + ['zone' => '9']);
        return $this->post('do-email', $more + self::form($html, 'do-email'));
    }

    private function editable(): void
    {
        foreach ([2, 3, 4] as $id) {
            $this->api->on('PATCH', self::RECORDS . "/{$id}", FakeApi::json(200, ['ok' => true, 'data' => ['id' => $id]]))
                ->on('DELETE', self::RECORDS . "/{$id}", FakeApi::json(200, ['ok' => true, 'data' => null]));
        }
    }

    public function test_google_on_an_empty_domain(): void
    {
        $html = $this->get('email', ['zone' => '9', 'dnsmail' => 'google']);
        $this->assertSame([], $this->changes(), 'a preview only');
        $this->assertStringContainsString('smtp.google.com', $html);
        $this->applyEmail(['dnsmail' => 'google']);
        $this->assertSame([
            ['name' => '@', 'type' => 'MX', 'content' => 'smtp.google.com', 'ttl' => 3600, 'priority' => 1],
            ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 include:_spf.google.com ~all', 'ttl' => 3600],
        ], $this->sent());
    }

    public function test_microsoft_replaces_the_old_mail_server_and_joins_the_one_spf_record(): void
    {
        $this->editable();
        array_push($this->records,
            ['id' => 2, 'name' => '@', 'type' => 'MX', 'content' => 'mail.old.test', 'priority' => 10],
            ['id' => 3, 'name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a include:shop.test ~all'],
            ['id' => 4, 'name' => 'autodiscover', 'type' => 'A', 'content' => '192.0.2.1'],
        );
        $q = ['dnsmail' => 'microsoft', 'dnsmx' => self::MS . '.'];

        $html = $this->applyEmail($q);
        $this->assertStringContainsString('Tick the box to confirm', $html);
        $this->assertSame([], $this->changes());

        $this->applyEmail($q, ['replace_ok' => '1']);
        $this->assertSame(['POST ' . self::RECORDS, 'PATCH ' . self::RECORDS . '/3', 'DELETE ' . self::RECORDS . '/2', 'DELETE ' . self::RECORDS . '/4', 'POST ' . self::RECORDS],
            array_map(static fn (array $c) => "{$c['method']} {$c['path']}", $this->changes()), 'the new mail server first, then the old one goes');
        $this->assertSame(['content' => 'v=spf1 a include:shop.test include:spf.protection.outlook.com ~all'], $this->sent('PATCH', self::RECORDS . '/3')[0], 'one SPF record, not two');
        $this->assertSame([self::MS, 'autodiscover.outlook.com'], array_column($this->sent(), 'content'));
        $this->assertSame(0, $this->sent()[0]['priority']);
    }

    /** @dataProvider mxNameProvider */
    public function test_the_microsoft_name_is_asked_for_and_checked(string $typed, ?string $host): void
    {
        $this->assertSame($host, PanelDnsResellerEmailSetup::microsoftHost($typed));
        $html = $this->get('email', ['zone' => '9', 'dnsmail' => 'microsoft', 'dnsmx' => $typed]);
        $this->assertSame($host !== null, str_contains($html, 'customAction=do-email#'));
        if ($host === null) $this->post('do-email', ['mail' => 'microsoft', 'mx' => $typed, 'plan' => 'x']);
        $this->assertSame([], $this->changes());
    }

    public static function mxNameProvider(): array
    {
        return [
            'as Microsoft shows it' => [' Example-com.mail.protection.outlook.com. ', 'example-com.mail.protection.outlook.com'],
            'the DNSSEC form'       => ['example-com.o-v1.mx.microsoft', 'example-com.o-v1.mx.microsoft'],
            'nothing'               => ['', null],
            'another host'          => ['mail.evil.test', null],
            'only the end'          => ['mail.protection.outlook.com', null],
            'the end in the middle' => ['a.mail.protection.outlook.com.evil.test', null],
            'text'                  => ['x y.mail.protection.outlook.com', null],
        ];
    }

    /** @dataProvider spfProvider */
    public function test_never_a_second_spf_record(array $spf, ?string $change, string $says): void
    {
        foreach ($spf as $i => $r) $this->records[] = ['id' => 2 + $i, 'name' => '@', 'ttl' => 300] + $r;
        $plan = PanelDnsResellerEmailSetup::plan('google', '', $this->records, 'example.com');
        $txt  = array_values(array_filter($plan['changes'], static fn ($c) => $c['type'] === 'TXT'));
        $this->assertSame([], array_filter($txt, static fn ($c) => $c['do'] === 'add'));
        $this->assertSame($change === null ? [] : [$change], array_column($txt, 'content'));
        $this->assertStringContainsString($says, implode(' ', array_merge($plan['already'], $plan['problems'], [''])));
    }

    public static function spfProvider(): array
    {
        $t = static fn (string $c, array $more = []) => ['type' => 'TXT', 'content' => $c] + $more;
        return [
            'quoted, before -all'  => [[$t('"v=spf1 mx " "-all"')], 'v=spf1 mx include:_spf.google.com -all', ''],
            'before a redirect'    => [[$t('v=spf1 redirect=x.test')], 'v=spf1 include:_spf.google.com redirect=x.test', ''],
            'there as neutral'     => [[$t('v=spf1 ?include:_spf.google.com mx ~all')], 'v=spf1 include:_spf.google.com mx ~all', ''],
            'there as soft fail'   => [[$t('v=spf1 mx ~Include:_spf.google.com -all')], 'v=spf1 mx include:_spf.google.com -all', ''],
            'there as fail'        => [[$t('v=spf1 -include:_spf.google.com ~all')], 'v=spf1 include:_spf.google.com ~all', ''],
            'there with a plus'    => [[$t('v=spf1 +include:_spf.google.com ~all')], null, 'may already send'],
            'there already'        => [[$t('v=spf1 include:_spf.google.com ~all')], null, 'may already send'],
            'two of them'          => [[$t('v=spf1 a ~all'), $t('v=spf1 mx ~all')], null, 'more than one SPF record'],
            'the old SPF type'     => [[['type' => 'SPF', 'content' => 'v=spf1 a ~all']], null, 'an old kind of it'],
            'locked'               => [[$t('v=spf1 a ~all', ['is_protected' => true])], null, 'locked'],
            'ten lookups already'  => [[$t('v=spf1 a mx ' . implode(' ', array_map(static fn ($i) => "include:s{$i}.test", range(1, 8))) . ' ~all')], null, 'as many senders as is allowed'],
        ];
    }

    public function test_a_working_google_setup_is_left_alone(): void
    {
        array_push($this->records,
            ['id' => 2, 'name' => '@', 'type' => 'MX', 'content' => 'ASPMX.L.GOOGLE.COM.', 'priority' => 1],
            ['id' => 3, 'name' => '@', 'type' => 'MX', 'content' => 'alt1.aspmx.l.google.com', 'priority' => 5],
            ['id' => 4, 'name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 include:_spf.google.com ~all'],
        );
        $this->assertStringContainsString('There is nothing to change here', $this->get('email', ['zone' => '9', 'dnsmail' => 'google']));
    }

    public function test_a_locked_mail_server_is_not_touched(): void
    {
        $this->records[] = ['id' => 2, 'name' => '@', 'type' => 'MX', 'content' => 'mail.old.test', 'priority' => 10, 'is_protected' => true];
        $plan = PanelDnsResellerEmailSetup::plan('google', '', $this->records, 'example.com');
        $this->assertNotContains('MX', array_column($plan['changes'], 'type'));
        $this->assertStringContainsString('locked record', $plan['problems'][0]);
    }

    public function test_only_what_was_shown_is_changed(): void
    {
        $form = self::form($this->get('email', ['zone' => '9', 'dnsmail' => 'google']), 'do-email');
        $this->records[] = ['id' => 2, 'name' => '@', 'type' => 'MX', 'content' => 'mail.new.test', 'priority' => 10];
        $html = $this->post('do-email', $form + ['replace_ok' => '1']);
        $this->assertStringContainsString('Your records have changed since this page was opened', $html);
        $this->assertSame([], $this->changes());
    }

    public function test_a_failure_half_way_says_what_is_left(): void
    {
        $n = 0;
        $this->api->on('POST', self::RECORDS, function (array $q, ?array $body) use (&$n) {
            if (++$n === 2) return FakeApi::json(422, ['ok' => false, 'error' => 'Record limit reached (100 records max).']);
            $this->records[] = ['id' => 50] + $body;
            return FakeApi::json(201, ['ok' => true, 'data' => ['id' => 50]]);
        });
        $html = $this->applyEmail(['dnsmail' => 'google']);
        $this->assertStringContainsString('Only a part was changed', $html);
        $this->assertStringContainsString('v=spf1 include:_spf.google.com', $html);
        $this->assertStringNotContainsString('>smtp.google.com<', $html);
    }

    // ── Nameservers ──────────────────────────────────────────────────────────

    private function nsForm(): array
    {
        return self::form($this->get('nameservers'), 'do-nameservers');
    }

    public function test_the_nameservers_change_to_the_domains_own_and_only_after_the_box(): void
    {
        $html = $this->get('nameservers');
        foreach (['ns1.old.test', 'ns2.old.test', 'ns1.acme.test', 'ns2.acme.test', 'Copy its records first', 'Check DNSSEC first'] as $shown) $this->assertStringContainsString($shown, $html);
        $this->assertSame([], $this->changes());

        $form = self::form($html, 'do-nameservers');
        $this->assertStringContainsString('Check DNSSEC first, then tick the box', $this->post('do-nameservers', $form));
        $this->assertSame([], $this->changes());

        // What the form says about nameservers or domains is not looked at.
        $next = $this->post('do-nameservers', $form + ['ds_ok' => '1', 'ns1' => 'ns1.evil.test', 'domainid' => '99']);
        $this->assertSame([['DomainUpdateNameservers', ['domainid' => 70, 'ns1' => 'ns1.acme.test', 'ns2' => 'ns2.acme.test']]], $this->changes());
        $this->assertCount(1, $this->redirects);
        $this->assertStringContainsString('from ns1.old.test, ns2.old.test to ns1.acme.test, ns2.acme.test', implode("\n", $GLOBALS['__activity_log']));
        $this->assertStringContainsString('up to 48 hours', $next);
    }

    /** @dataProvider refusedProvider */
    public function test_the_nameservers_are_not_changed(\Closure $setUp, string $says, array $params = []): void
    {
        $form = $this->nsForm();
        \WHMCS\Cache\Store::clear();
        $setUp($this);
        $shown = $this->get('nameservers', ['zone' => '9'], $params);
        $html  = $this->post('do-nameservers', $form + ['ds_ok' => '1'], $params);
        $this->assertSame([], $this->changes());
        $this->assertStringContainsString(htmlspecialchars($says, ENT_QUOTES), $html);
        $this->assertStringNotContainsString('customAction=do-nameservers', $shown, 'and there is no button for it');
    }

    public static function refusedProvider(): array
    {
        $domain = static fn (array $d) => static fn (self $t) => $t->domains = [(object) ($d + ['id' => 70, 'userid' => 7, 'domain' => 'example.com', 'status' => 'Active'])];
        $zone   = static fn (array $z) => static fn (self $t) => $t->zone = $z + $t->zone;
        $user   = static fn ($answer) => static function (self $t) use ($answer) {
            CurrentUser::signIn(2, 7, 1); // an invited user
            $t->whmcs['GetUserPermissions'] = $answer;
        };
        $mine = 'This domain was not bought here';
        return [
            "another client's domain"   => [$domain(['userid' => 8]), $mine],
            'not active'                => [$domain(['status' => 'Pending Transfer']), $mine],
            'another name'              => [$domain(['domain' => 'example.org']), $mine],
            'the "any name" setting does not help' => [$domain(['userid' => 8]), $mine, ['configoption12' => 'on']],
            'WHMCS cannot say'          => [static fn () => \WHMCS\Database\Capsule::$handler = static fn () => throw new \RuntimeException('db'), 'We could not check this name'],
            'the name is there twice'   => [static fn (self $t) => $t->domains[] = (object) ['id' => 71, 'userid' => 7, 'domain' => 'example.com', 'status' => 'Active'], $mine],
            'not live: no server'       => [$zone(['provider_id' => null]), 'not live here yet'],
            'not live: not active'      => [$zone(['status' => 'provisioning']), 'not live here yet'],
            'only one nameserver'       => [$zone(['nameservers' => ['ns1.acme.test', 'NS1.acme.test.']]), 'could not read the nameservers'],
            'no nameservers of its own' => [$zone(['nameservers' => []]), 'could not read the nameservers', ['configoption4' => 'ns1.other.test', 'configoption5' => 'ns2.other.test']],
            'not host names'            => [$zone(['nameservers' => ['ns1.acme.test', 'a b.test', 'x']]), 'could not read the nameservers'],
            'a user without the permission' => [$user(['result' => 'success', 'permissions' => ['productsso', 'domains']]), 'may not change domains'],
            'permissions cannot be read' => [$user(['result' => 'error']), 'may not change domains'],
            'nobody signed in'          => [static fn () => CurrentUser::reset(), 'may not change domains'],
            'the registrar cannot be asked' => [static fn (self $t) => $t->whmcs['DomainGetNameservers'] = ['result' => 'error', 'message' => 'x'], 'could not read the current nameservers'],
        ];
    }

    public function test_a_user_with_the_domain_permission_may(): void
    {
        CurrentUser::signIn(2, 7, 1);
        $this->whmcs['GetUserPermissions'] = ['result' => 'success', 'permissions' => ['productsso', 'managedomains']];
        $this->post('do-nameservers', $this->nsForm() + ['ds_ok' => '1']);
        $this->assertCount(1, $this->changes());
    }

    public function test_nameservers_that_changed_since_the_page_was_opened_are_shown_again(): void
    {
        $form = $this->nsForm();
        $this->whmcs['DomainGetNameservers']['ns1'] = 'ns9.old.test';
        $this->assertStringContainsString('Look at them again', $this->post('do-nameservers', $form + ['ds_ok' => '1']));
        $this->assertSame([], $this->changes());
    }

    public function test_a_registrar_error_is_not_shown_to_the_customer(): void
    {
        $this->whmcs['DomainUpdateNameservers'] = ['result' => 'error', 'message' => 'API key for acct-7 rejected'];
        $html = $this->post('do-nameservers', $this->nsForm() + ['ds_ok' => '1']);
        $this->assertStringContainsString('The nameservers were not changed', $html);
        $this->assertStringNotContainsString('acct-7', $html);
        $this->assertStringContainsString('NOT changed', implode("\n", $GLOBALS['__activity_log']));
        $this->assertSame([], $this->redirects);
    }

    public function test_nothing_to_do_when_they_are_set_already(): void
    {
        $this->whmcs['DomainGetNameservers'] = ['result' => 'success', 'ns1' => 'ns2.acme.test', 'ns2' => 'NS1.ACME.TEST'];
        $html = $this->get('nameservers');
        $this->assertStringContainsString('There is nothing to change', $html);
        $this->assertStringNotContainsString('customAction=do-nameservers', $html);
    }

    /** The field is there without JavaScript; dns.js hides it for another mail service. */
    public function test_the_mail_server_field_belongs_to_microsoft(): void
    {
        $page = $this->get('email', ['zone' => '9', 'dnsmail' => 'google']);
        $this->assertMatchesRegularExpression('/<div class="form-group[^"]*" data-dnsm-mail="microsoft">\s*<label for="dnsm-mx">/', $page);
        $this->assertStringContainsString('name="dnsmail" value="microsoft"', $page);
        $this->assertStringContainsString("getAttribute('data-dnsm-mail')", (string) file_get_contents(__DIR__ . '/../modules/servers/paneldnsreseller/templates/client/dns.js'));
    }

    /** @dataProvider checkProvider */
    public function test_does_the_domain_point_here(array|false $seen, string $says): void
    {
        $this->dns['example.com NS'] = $seen === false ? false : array_map(static fn (string $ns) => ['type' => 'NS', 'target' => $ns], $seen);
        $this->get('nameservers');
        $this->get('records');
        $this->assertSame([], $this->asked, 'a page never waits for DNS');

        $this->post('do-ns-check');
        $this->assertSame(['example.com NS'], $this->asked);
        $page = $this->get('nameservers');
        $this->assertStringContainsString($says, $page);
        // Each nameserver is an item of a list, not one line of names.
        foreach ($seen ?: [] as $ns) $this->assertStringContainsString('<li>' . strtolower($ns) . '</li>', substr($page, (int) strpos($page, 'id="dnsm-check"')));
        $this->post('do-ns-check');
        $this->assertCount(1, $this->asked, 'the answer is kept');
        $this->assertSame($says === 'Yes, your domain points here.', str_contains($this->get('records'), 'Your domain points here.'));
    }

    public static function checkProvider(): array
    {
        return [
            'yes'       => [['NS2.acme.test', 'ns1.acme.test'], 'Yes, your domain points here.'],
            'partly'    => [['ns1.acme.test', 'ns1.old.test'], 'Only some of its nameservers are ours'],
            'no'        => [['ns1.old.test'], 'this can take up to 48 hours'],
            'no answer' => [false, 'We could not tell'],
        ];
    }

    /** CREATE-WARN-01 */
    public function test_a_new_domain_with_a_warning_says_so(): void
    {
        $this->domains[] = (object) ['id' => 71, 'userid' => 7, 'domain' => 'example.net', 'status' => 'Active'];
        foreach ([['Record www was refused.'], []] as $warnings) {
            $this->api->on('POST', '/api/v1/zones', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.net', 'provider_id' => 3], 'warnings' => $warnings]));
            $html = $this->post('do-zone-create', ['name' => 'example.net']);
            $this->assertSame($warnings !== [], str_contains($html, 'some of its first records could not be'));
            $this->assertStringNotContainsString('was refused', $html);
        }
    }

    // ── The same rules for every one of these forms ──────────────────────────

    /** @dataProvider formProvider */
    public function test_forged_and_expired_forms_change_nothing(string $action): void
    {
        $good = ['ds_ok' => '1', 'plan' => 'x', 'mail' => 'google', 'pick' => ['x']];
        $html = $this->post($action, $good + ['zone_id' => '8']);
        $this->assertStringContainsString('could not find that', $html, "another customer's domain");
        $this->assertStringNotContainsString('victim', $html);

        $html = $this->post($action, $good + ['csrf' => 'old']);
        $this->assertStringContainsString('This page was open for too long', $html);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->get($action, $good + ['zone' => '9', 'zone_id' => '9', 'csrf' => 'tok']);
        $this->assertSame([], $this->changes());
        $this->assertSame([], $this->asked);
        $this->assertSame([], $this->redirects);
        $this->assertContains($action, PanelDnsResellerService::EMBEDDED_ACTIONS, 'so the service status and permission checks apply');
    }

    public static function formProvider(): array
    {
        return [['do-scan'], ['do-scan-add'], ['do-email'], ['do-nameservers'], ['do-ns-check']];
    }

    /** @dataProvider pageProvider */
    public function test_another_customers_domain_cannot_be_opened(string $action): void
    {
        $html = $this->get($action, ['zone' => '8', 'dnsmail' => 'google']);
        $this->assertStringContainsString('could not find that', $html);
        $this->assertStringNotContainsString('victim', $html);
    }

    public static function pageProvider(): array
    {
        return [['scan'], ['email'], ['nameservers']];
    }
}
