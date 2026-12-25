<?php

use PHPUnit\Framework\TestCase;

/**
 * STAFF-VIEW-01 (v1.10.0): staff read a service's domains and records on the service page.
 * Service 500 of client 7 has sub-client 42.
 *
 * @covers \PanelDnsResellerStaffView
 */
final class StaffViewTest extends TestCase
{
    private FakeApi $api;

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        PanelDnsResellerApi::resetRateLimitState();
        $_GET = [];
        $page = static fn (array $rows, int $total) => FakeApi::json(200, ['ok' => true, 'data' => $rows, 'meta' => ['total' => $total]]);
        $this->api = (new FakeApi())
            ->on('GET', '/api/v1/sub-clients/42/summary', FakeApi::json(200, ['ok' => true, 'data' => ['sub_client' => ['id' => 42, 'status' => 'active']]]))
            ->on('GET', '/api/v1/zones', $page([
                ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42, 'status' => 'active'],
                ['id' => 8, 'name' => 'victim.com', 'sub_client_id' => 41, 'status' => 'active'],
            ], 60))
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]))
            ->on('GET', '/api/v1/zones/8', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 8, 'name' => 'victim.com', 'sub_client_id' => 41]]))
            ->on('GET', '/api/v1/zones/9/records', $page([
                ['id' => 1, 'name' => '@', 'type' => 'MX', 'content' => 'mail.example.com', 'priority' => 10, 'ttl' => 3600],
                ['id' => 2, 'name' => 'x', 'type' => 'TXT', 'content' => '"><script>alert(1)</script>', 'ttl' => 300],
            ], 250));
        PanelDnsResellerService::$apiFactory = fn () => $this->api;
    }

    protected function tearDown(): void
    {
        PanelDnsResellerService::$apiFactory = null;
        \WHMCS\Cache\Store::clear();
        $_GET = [];
    }

    private function view(array $query = []): string
    {
        $_GET = $query;
        $card = PanelDnsResellerService::adminServicesTabFields(['serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'model' => (object) ['dedicatedip' => '42']])['PanelDNS'];
        $this->assertSame(1, preg_match('/<h3>DNS records<\/h3>(.*)<\/div><p class="dnsm-help">Module version/s', $card, $m), 'the DNS records part of the card');
        return $m[1];
    }

    public function test_nothing_is_loaded_until_it_is_asked_for(): void
    {
        $html = $this->view();
        $this->assertSame(1, preg_match_all('/<a [^>]*href="([^"]*)"/', $html, $links));
        $this->assertSame(['clientsservices.php?userid=7&amp;id=500&amp;paneldnsview=1'], $links[1]);
        $this->assertSame('Show domains and records', strip_tags($html));
        $this->assertCount(2, $this->api->calls, 'the summary and the names, as before');
        $this->assertSame([], $this->api->callsTo('GET', '/api/v1/zones/9/records'));
    }

    public function test_the_domains_of_this_service_with_their_links(): void
    {
        $html = $this->view(['paneldnsview' => '1']);
        $this->assertStringContainsString('>example.com</a>', $html);
        $this->assertStringNotContainsString('victim.com', $html);
        $this->assertStringContainsString('href="https://paneldns.test/zones/9" target="_blank" rel="noopener noreferrer"', $html);
        $this->assertStringContainsString('Page 1 of 2, 60 in total', $html);
        $this->assertStringContainsString('paneldnspage=2', $html);
    }

    public function test_the_records_of_a_domain_are_text(): void
    {
        $html = $this->view(['paneldnsview' => '1', 'paneldnszone' => '9', 'paneldnspage' => '2']);
        $this->assertStringContainsString('10 mail.example.com', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('Page 2 of 3', $html);
        $this->assertSame(['page' => '2', 'per_page' => '100'], $this->api->callsTo('GET', '/api/v1/zones/9/records')[0]['query']);
        foreach (['<form', '<input', '<button'] as $tag) $this->assertStringNotContainsString($tag, $html, 'to read only');
        foreach ($this->api->calls as $c) $this->assertSame('GET', $c['method']);
    }

    public function test_a_domain_of_someone_else_is_not_shown(): void
    {
        $html = $this->view(['paneldnsview' => '1', 'paneldnszone' => '8']);
        $this->assertStringContainsString('does not belong to this service', $html);
        $this->assertStringNotContainsString('victim.com', $html);
        $this->assertSame([], $this->api->callsTo('GET', '/api/v1/zones/8/records'));
        foreach (['9/../8', ['9'], '-9', '9 '] as $odd) $this->view(['paneldnsview' => '1', 'paneldnszone' => $odd, 'paneldnspage' => ['x']]);
        $this->assertSame([], $this->api->callsTo('GET', '/api/v1/zones/8/records'));
    }

    public function test_a_failure_says_what_to_do(): void
    {
        foreach ([403 => 'zones:read and records:read', 502 => 'did not answer', 404 => 'any more'] as $status => $says) {
            $this->api->on('GET', '/api/v1/zones/9/records', FakeApi::json($status, ['ok' => false, 'error' => '<b>secret</b>']));
            $html = $this->view(['paneldnsview' => '1', 'paneldnszone' => '9']);
            $this->assertStringContainsString($says, $html);
            $this->assertStringNotContainsString('secret', $html);
        }
    }
}
