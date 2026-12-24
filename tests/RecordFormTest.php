<?php

/**
 * RECORD-FORM-01, RECORD-NOTE-01, SEARCH-01, INPUT-ENC-01, PRIORITY-CLEAR-01 (v1.10.0):
 * the record form with a field per part, notes, and finding records and domains.
 *
 * @covers \PanelDnsResellerRecord
 * @covers \PanelDnsEmbeddedDnsManager
 */
final class RecordFormTest extends DnsPageCase
{
    /** @dataProvider guidedProvider */
    public function test_the_fields_of_a_type_become_one_value(array $post, array $sent): void
    {
        $this->post('do-record-create', $post);
        $this->assertEquals($sent + ['ttl' => 3600], array_intersect_key($this->sent()[0], $sent + ['ttl' => 1]));
        $this->assertCount(1, $this->redirects);
    }

    public static function guidedProvider(): array
    {
        $hash = str_repeat('ab', 32);
        return [
            'SRV'   => [['type' => 'SRV', 'name' => '_sip._tcp', 'priority' => '10', 'srv_weight' => '5', 'srv_port' => '5060', 'srv_target' => 'sip.example.net'], ['name' => '_sip._tcp', 'type' => 'SRV', 'content' => '5 5060 sip.example.net', 'priority' => 10]],
            'CAA'   => [['type' => 'CAA', 'name' => '', 'caa_flags' => '0', 'caa_tag' => 'issue', 'caa_value' => 'letsencrypt.org'], ['name' => '@', 'type' => 'CAA', 'content' => '0 issue "letsencrypt.org"']],
            'TLSA'  => [['type' => 'TLSA', 'name' => '_443._tcp', 'tlsa_usage' => '3', 'tlsa_selector' => '1', 'tlsa_matching' => '1', 'tlsa_data' => $hash], ['name' => '_443._tcp', 'type' => 'TLSA', 'content' => "3 1 1 {$hash}"]],
            'SSHFP' => [['type' => 'SSHFP', 'name' => 'srv', 'sshfp_algorithm' => '4', 'sshfp_type' => '2', 'sshfp_fingerprint' => $hash], ['name' => 'srv', 'type' => 'SSHFP', 'content' => "4 2 {$hash}"]],
            'raw wins over the fields' => [['type' => 'SRV', 'name' => '_x._tcp', 'priority' => '1', 'srv_weight' => '0', 'srv_port' => '', 'srv_target' => '', 'raw_content' => '7 443 a.example.net'], ['name' => '_x._tcp', 'type' => 'SRV', 'content' => '7 443 a.example.net']],
            'no JavaScript: the one Value field' => [['type' => 'CAA', 'name' => '@', 'content' => '0 iodef "mailto:a@example.com"'], ['name' => '@', 'type' => 'CAA', 'content' => '0 iodef "mailto:a@example.com"']],
            'ALIAS' => [['type' => 'ALIAS', 'name' => '@', 'content' => 'lb.example.net'], ['name' => '@', 'type' => 'ALIAS', 'content' => 'lb.example.net']],
        ];
    }

    /** @dataProvider wrongProvider */
    public function test_a_wrong_value_is_explained_and_not_sent(array $post, string $message): void
    {
        $html = $this->post('do-record-create', $post);
        $this->assertStringContainsString(htmlspecialchars($message, ENT_QUOTES), $html);
        $this->assertSame([], $this->changes());
        foreach ($post as $k => $v) {
            if ($v !== '' && $k !== 'caa_flags') /* a list keeps only what it offers */ $this->assertStringContainsString('value="' . htmlspecialchars($v, ENT_QUOTES) . '"', $html, "{$k} is still in the form");
        }
    }

    public static function wrongProvider(): array
    {
        return [
            'port'        => [['type' => 'SRV', 'name' => '_sip._tcp', 'priority' => '10', 'srv_weight' => '5', 'srv_port' => '99999', 'srv_target' => 'sip.example.net'], '"Port" does not look right'],
            'no server'   => [['type' => 'SRV', 'name' => '_sip._tcp', 'priority' => '10', 'srv_weight' => '5', 'srv_port' => '1', 'srv_target' => ''], 'Fill in "Server"'],
            'a quote'     => [['type' => 'CAA', 'name' => '@', 'caa_flags' => '0', 'caa_tag' => 'issue', 'caa_value' => 'x" 0 issue "evil'], '"Company or address" does not look right'],
            'a list that has no such choice' => [['type' => 'CAA', 'name' => '@', 'caa_flags' => '7', 'caa_tag' => 'issue', 'caa_value' => 'x.org'], 'Choose an option for'],
            'IPv4'        => [['type' => 'A', 'name' => 'www', 'content' => '300.1.1.1'], 'Enter an IPv4 address'],
            'an address where a name belongs' => [['type' => 'CNAME', 'name' => 'www', 'content' => '192.0.2.1'], 'need a name, like host.example.com'],
            'a web address' => [['type' => 'CNAME', 'name' => 'www', 'content' => 'https://example.net/'], 'without http://'],
            'ALIAS, not a full name' => [['type' => 'ALIAS', 'name' => '@', 'content' => 'lb'], 'Enter a full name'],
        ];
    }

    public function test_only_the_chosen_types_fields_can_be_sent(): void
    {
        $form = self::form($this->get('records'), 'do-record-create');
        $this->assertSame(['csrf', 'enc', 'zone_id', 'type', 'name', 'content', 'priority', 'note', 'ttl'], array_keys($form));

        $this->records[] = ['id' => 5, 'name' => '_sip._tcp', 'type' => 'SRV', 'content' => '5 5060 sip.example.net', 'ttl' => 300, 'priority' => 10, 'comment' => 'phones'];
        $form = self::form($this->get('records', ['zone' => '9', 'edit' => '5']), 'do-record-update');
        $this->assertSame(['5', '5060', 'sip.example.net', '', '10', 'phones'], [$form['srv_weight'], $form['srv_port'], $form['srv_target'], $form['raw_content'], $form['priority'], $form['note']]);
        $this->assertArrayNotHasKey('content', $form);
        $this->assertArrayNotHasKey('caa_value', $form);
    }

    public function test_a_value_the_fields_cannot_show_opens_as_one_line(): void
    {
        $this->records[] = ['id' => 5, 'name' => '@', 'type' => 'CAA', 'content' => '0 contactemail "a@example.com"', 'ttl' => 300];
        $html = $this->get('records', ['zone' => '9', 'edit' => '5']);
        $this->assertSame('0 contactemail "a@example.com"', self::form($html, 'do-record-update')['raw_content']);
        $this->assertSame(1, self::dom($html)->query('//fieldset[@data-dnsm-parts="CAA"]//details[@open]')->length);
    }

    public function test_without_javascript_another_type_shows_its_fields_and_saves_nothing(): void
    {
        $html = $this->post('do-record-create', ['type' => 'SRV', 'name' => '_sip._tcp', 'content' => '', 'show_fields' => '1']);
        $form = self::form($html, 'do-record-create');
        $this->assertSame(['SRV', '_sip._tcp', '0'], [$form['type'], $form['name'], $form['srv_weight']]);
        $this->assertSame([], $this->changes());
        $this->assertSame([], $this->redirects);
        $this->assertStringContainsString('<noscript><button type="submit"', $html);
    }

    public function test_alias_refusals_are_in_the_customers_words(): void
    {
        $this->api->on('POST', self::RECORDS, FakeApi::json(422, ['ok' => false, 'error' => 'ALIAS records are not available for this zone: every DNS server it is served from must support them.', 'code' => 422]));
        $this->assertStringContainsString('ALIAS records are not available for this domain. Use A or AAAA records instead.', $this->post('do-record-create', ['type' => 'ALIAS', 'name' => '@', 'content' => 'lb.example.net']));
    }

    public function test_an_existing_record_cannot_be_turned_into_an_alias(): void
    {
        $this->records[] = ['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 300];
        $this->assertSame(0, self::dom($this->get('records', ['zone' => '9', 'edit' => '5']))->query('//option[@value="ALIAS"]')->length);
        $this->assertSame(1, self::dom($this->get('records'))->query('//select[@id="dnsm-type"]/option[@value="ALIAS"]')->length);
    }

    /** B19: up to 1.9.9 a record changed from MX to another type kept its priority for good. */
    public function test_a_priority_is_cleared_when_the_type_has_none(): void
    {
        $this->api->on('PATCH', self::RECORDS . '/5', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 5]]));
        $this->post('do-record-update', ['record_id' => '5', 'type' => 'A', 'name' => 'mail', 'content' => '192.0.2.1']);
        $body = $this->sent('PATCH', self::RECORDS . '/5')[0];
        $this->assertArrayHasKey('priority', $body);
        $this->assertNull($body['priority']);
    }

    // ── Notes ────────────────────────────────────────────────────────────────

    public function test_a_note_is_shown_kept_and_can_be_emptied(): void
    {
        $this->api->on('PATCH', self::RECORDS . '/5', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 5]]));
        $this->records[] = ['id' => 5, 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 300, 'comment' => '<b>shop</b>'];
        $html = $this->get('records');
        $this->assertStringContainsString('Note: &lt;b&gt;shop&lt;/b&gt;', $html);
        $this->assertStringContainsString('Our support team can read and change it too', $html);

        foreach (['new shop' => 'new shop', '' => null] as $note => $sent) {
            $this->post('do-record-update', ['record_id' => '5', 'type' => 'A', 'name' => 'www', 'content' => '192.0.2.1', 'note' => (string) $note]);
            $this->assertSame($sent, $this->sent('PATCH', self::RECORDS . '/5')[$sent === null ? 1 : 0]['comment']);
        }
        $this->assertStringContainsString('up to 500 characters', $this->post('do-record-create', ['type' => 'A', 'name' => 'a', 'content' => '192.0.2.1', 'note' => str_repeat('x', 501)]));
    }

    public function test_an_older_panel_dns_without_notes_has_no_note_field(): void
    {
        unset($this->records[0]['comment']);
        $this->assertArrayNotHasKey('note', self::form($this->get('records'), 'do-record-create'));
        $this->post('do-record-create', ['type' => 'A', 'name' => 'a', 'content' => '192.0.2.1']);
        $this->assertArrayNotHasKey('comment', $this->sent()[0]);
    }

    public function test_the_resellers_private_domain_notes_are_never_shown(): void
    {
        $this->zone['notes'] = 'PRIVATE: slow payer';
        foreach (['zones', 'records', 'scan', 'email', 'nameservers'] as $page) $this->assertStringNotContainsString('slow payer', $this->get($page), $page);
    }

    // ── Quotes in a form (INPUT-ENC-01) ──────────────────────────────────────

    /** @dataProvider quoteProvider */
    public function test_quotes_arrive_as_they_were_typed(string $enc, string $sent, string $stored): void
    {
        $this->post('do-record-create', ['enc' => $enc, 'type' => 'TXT', 'name' => '@', 'content' => $sent]);
        $this->assertSame($stored, $this->sent()[0]['content']);
    }

    public static function quoteProvider(): array
    {
        return [
            'fields arrive encoded'          => ['&amp;&quot;', 'a=&quot;b&quot; &amp;amp; c', 'a="b" &amp; c'],
            'fields arrive as typed'         => ['&"', 'a="b" &quot;', 'a="b" &quot;'],
            'a form without the known value' => ['', 'a &amp; b', 'a &amp; b'],
        ];
    }

    // ── Search (SEARCH-01) ───────────────────────────────────────────────────

    public function test_records_can_be_searched_filtered_and_paged(): void
    {
        for ($i = 1; $i <= 250; $i++) $this->records[] = ['id' => $i + 10, 'name' => "host{$i}", 'type' => $i % 2 ? 'A' : 'TXT', 'content' => $i % 2 ? '192.0.2.1' : "text {$i}", 'ttl' => 300, 'comment' => $i === 7 ? 'Printer' : null];
        $rows = fn (string $html): int => self::dom($html)->query('//tbody/tr')->length;

        $html = $this->get('records');
        $this->assertSame(100, $rows($html));
        $this->assertStringContainsString('Page 1 of 3', $html);
        $this->assertSame(51, $rows($this->get('records', ['zone' => '9', 'dnspage' => '3'])));
        $this->assertSame(1, $rows($this->get('records', ['zone' => '9', 'dnsq' => 'HOST17.example.com'])), 'the whole name, in any case');
        $this->assertSame(1, $rows($this->get('records', ['zone' => '9', 'dnsq' => 'printer'])), 'and the note');
        $this->assertSame(0, $rows($this->get('records', ['zone' => '9', 'dnsq' => '192.0.2', 'dnstype' => 'TXT'])), 'both have to match');

        $html = $this->get('records', ['zone' => '9', 'dnsq' => 'example', 'dnstype' => 'txt']);
        $this->assertStringContainsString('125 records found', $html);
        $this->assertStringContainsString('dnsq=example&amp;dnstype=TXT&amp;dnspage=2', $html, 'the next page keeps the search');
        $this->assertStringContainsString('251 of 100 used.', $html, 'the count for the plan is of all records');
        $this->assertStringContainsString('No records to show here', $this->get('records', ['zone' => '9', 'dnsq' => 'nothing']));
        $this->assertStringContainsString('No records to show here', $this->get('records', ['zone' => '9', 'dnspage' => '99']));
    }

    public function test_a_short_list_has_no_search_form(): void
    {
        $this->assertStringNotContainsString('role="search"', $this->get('records'));
        $this->assertStringNotContainsString('role="search"', $this->get('zones', []));
    }

    public function test_a_domain_search_asks_panel_dns_and_stays_with_this_customer(): void
    {
        $this->api->on('GET', '/api/v1/zones', fn (array $q) => self::listing(isset($q['search'])
            ? [['id' => 9, 'name' => 'shop.example.com', 'sub_client_id' => 42, 'status' => 'active'], ['id' => 8, 'name' => 'shop.victim.com', 'sub_client_id' => 41, 'status' => 'active']]
            : [$this->zone], 50));
        $html = $this->get('zones', ['dnsq' => ' SHOP ', 'dnspage' => '2']);

        $this->assertSame(['sub_client_id' => '42', 'page' => '2', 'search' => 'shop'], $this->api->callsTo('GET', '/api/v1/zones')[0]['query']);
        $this->assertStringContainsString('shop.example.com', $html);
        $this->assertStringNotContainsString('victim', $html, "never another customer's, whatever comes back");
        $this->assertStringNotContainsString('domains used', $html, 'the number found is not the number used');
        $this->assertSame('SHOP', self::dom($html)->query('//input[@name="dnsq"]')->item(0)->getAttribute('value'));
    }
}
