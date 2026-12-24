<?php

use PHPUnit\Framework\TestCase;

/**
 * The embedded zone manager against canned PanelDNS responses: import field and size
 * cap (finding 3), zone-list paging (finding 7), and the API calls a page costs.
 *
 * Rendered flows use $_SESSION as a plain array: the manager only calls session_start()
 * while headers can still be sent, which is never the case under PHPUnit.
 *
 * @covers \PanelDnsEmbeddedDnsManager
 */
final class EmbeddedDnsManagerTest extends TestCase
{
    // ── Import payload ─────────────────────────────────────────────────────────

    public function test_import_payload_uses_the_zone_file_field(): void
    {
        $this->assertSame(['zone_file' => "@ 3600 IN A 192.0.2.1\n"], PanelDnsEmbeddedDnsManager::buildImportPayload("@ 3600 IN A 192.0.2.1\n"));
    }

    public function test_import_accepts_exactly_51200_characters(): void
    {
        $text = str_repeat('a', PanelDnsEmbeddedDnsManager::IMPORT_MAX_CHARS);
        $this->assertSame(51200, PanelDnsEmbeddedDnsManager::IMPORT_MAX_CHARS, 'matches PanelDNS zone_file max:51200');
        $this->assertSame($text, PanelDnsEmbeddedDnsManager::buildImportPayload($text)['zone_file']);
    }

    public function test_import_rejects_one_character_over_with_a_clear_message(): void
    {
        try {
            PanelDnsEmbeddedDnsManager::buildImportPayload(str_repeat('a', PanelDnsEmbeddedDnsManager::IMPORT_MAX_CHARS + 1));
            $this->fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('too large', $e->getMessage());
            $this->assertStringContainsString('51,201 characters', $e->getMessage());
            $this->assertStringContainsString('51,200 characters', $e->getMessage());
        }
    }

    public function test_import_counts_characters_not_bytes(): void
    {
        // IMPORT-CHARS-01: PanelDNS's max:51200 counts characters (Laravel uses mb_strlen).
        // 51,200 two-byte characters (102,400 bytes) are accepted; up to 1.9.7 anything
        // over 51,200 bytes was refused here although PanelDNS would take it.
        $text = str_repeat('é', 51200);
        $this->assertSame(102400, strlen($text));
        $this->assertSame($text, PanelDnsEmbeddedDnsManager::buildImportPayload($text)['zone_file']);

        // A four-byte character (U+1F310) counts once too: 51,200 of them, 204,800 bytes.
        $globe = "\xF0\x9F\x8C\x90";
        $this->assertSame(51200, mb_strlen(PanelDnsEmbeddedDnsManager::buildImportPayload(str_repeat($globe, 51200))['zone_file'], 'UTF-8'));

        $this->expectException(\InvalidArgumentException::class);
        PanelDnsEmbeddedDnsManager::buildImportPayload(str_repeat('é', 51201));
    }

    public function test_import_rejects_invalid_utf8(): void
    {
        // json_encode() refuses it, so the request would have gone out without zone_file.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('UTF-8');
        PanelDnsEmbeddedDnsManager::buildImportPayload("@ 3600 IN TXT \xC3\x28\n");
    }

    public function test_import_rejects_empty_text(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PanelDnsEmbeddedDnsManager::buildImportPayload("  \n ");
    }

    // ── Rendered flows ─────────────────────────────────────────────────────────

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        PanelDnsResellerApi::resetRateLimitState();
        $_SESSION = [];
        $_POST = [];
        $_GET = [];
    }

    protected function tearDown(): void
    {
        \WHMCS\Cache\Store::clear();
        unset($_SERVER['REQUEST_METHOD']);
        $_SESSION = [];
        $_POST = [];
        $_GET = [];
    }

    private static function startSession(): void
    {
        // Sessions cannot start under PHPUnit (output already sent); $_SESSION is used
        // as a plain array, as the manager does in that case.
        $_SESSION = $_SESSION ?? [];
    }

    private static function zonePage(int $page, int $total, int $subClientId = 42): array
    {
        $rows = [];
        for ($i = ($page - 1) * 50 + 1; $i <= min($total, $page * 50); $i++) {
            $rows[] = ['id' => $i, 'name' => "z{$i}.test", 'status' => 'active', 'sub_client_id' => $subClientId];
        }
        return FakeApi::json(200, ['ok' => true, 'data' => $rows, 'meta' => ['page' => $page, 'per_page' => 50, 'total' => $total]]);
    }

    /** SEARCH-01 (v1.10.0): 50 on a page, and a second page instead of one long list. */
    public function test_zone_list_reaches_every_zone_not_just_the_first_50(): void
    {
        self::startSession();
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $api = (new FakeApi())->on('GET', '/api/v1/zones', fn (array $q) => self::zonePage((int) ($q['page'] ?? 1), 73));
        $out = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('zones');

        $this->assertSame('templates/client/zones-list', $out['templatefile']);
        $this->assertCount(50, $out['vars']['zones']);
        $this->assertSame(73, $out['vars']['zones_total']);
        $this->assertSame(['page' => 1, 'pages' => 2, 'prev' => 0, 'next' => 2], $out['vars']['pager']);
        $this->assertSame('42', $api->calls[0]['query']['sub_client_id']);

        $_GET = ['dnspage' => '2'];
        $out  = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('zones');
        $_GET = [];
        $this->assertCount(23, $out['vars']['zones']);
        $this->assertSame('z73.test', end($out['vars']['zones'])['name']);
        $this->assertSame(['page' => 2, 'pages' => 2, 'prev' => 1, 'next' => 0], $out['vars']['pager']);
    }

    public function test_import_posts_zone_file_and_returns_to_the_records_page(): void
    {
        self::startSession();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SESSION['paneldns_csrf_500'] = 'tok';
        $_POST = ['csrf' => 'tok', 'zone_id' => '9', 'zone_file' => "@ 3600 IN A 192.0.2.1\n", 'replace_ok' => '1'];
        $_GET  = [];

        $api = (new FakeApi())
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]))
            ->on('POST', '/api/v1/zones/9/import', FakeApi::json(200, ['ok' => true, 'data' => null]))
            ->on('GET', '/api/v1/zones/9/records', FakeApi::json(200, ['ok' => true, 'data' => [
                ['id' => 1, 'name' => '@', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 3600],
            ], 'meta' => ['page' => 1, 'per_page' => 500, 'total' => 1]]))
            ->on('GET', '/api/v1/zones/9/dnssec', FakeApi::json(422, ['ok' => false, 'error' => 'Zone has no provider.', 'code' => 422]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['nameservers' => ['ns1.acme.test']]]));

        $out = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('do-zone-import');

        $import = $api->callsTo('POST', '/api/v1/zones/9/import');
        $this->assertCount(1, $import);
        $this->assertSame(['zone_file' => "@ 3600 IN A 192.0.2.1\n"], $import[0]['body']);

        // REDIRECT-01: lands on the records page of the zone (its id was only in POST).
        $this->assertSame('templates/client/zone-records', $out['templatefile']);
        $this->assertSame('success', $out['vars']['flash']['type']);
        $this->assertStringContainsString('Import finished', $out['vars']['flash']['msg']);
        $this->assertStringNotContainsString('?', $out['vars']['flash']['msg'], 'no made-up record count');

        // The ownership lookup is memoised: one GET of the zone for import + re-render.
        $this->assertCount(1, $api->callsTo('GET', '/api/v1/zones/9'));
    }

    public function test_oversized_import_never_reaches_panel_dns(): void
    {
        self::startSession();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SESSION['paneldns_csrf_500'] = 'tok';
        $_POST = ['csrf' => 'tok', 'zone_id' => '9', 'zone_file' => str_repeat('x', 51201)];

        $api = (new FakeApi())
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]))
            ->on('GET', '/api/v1/zones', fn (array $q) => self::zonePage(1, 1));

        $out = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('do-zone-import');

        $this->assertSame([], $api->callsTo('POST', '/api/v1/zones/9/import'));
        $this->assertSame('error', $out['vars']['flash']['type']);
        $this->assertStringContainsString('51,200 characters', $out['vars']['flash']['msg']);
    }

    public function test_record_update_does_not_refetch_the_record(): void
    {
        self::startSession();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SESSION['paneldns_csrf_500'] = 'tok';
        $_POST = ['csrf' => 'tok', 'zone_id' => '9', 'record_id' => '5', 'name' => 'www', 'type' => 'A', 'content' => '192.0.2.7', 'ttl' => '300'];

        $api = (new FakeApi())
            ->on('GET', '/api/v1/zones/9', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42]]))
            ->on('PATCH', '/api/v1/zones/9/records/5', FakeApi::json(200, ['ok' => true, 'data' => []]))
            ->on('GET', '/api/v1/zones/9/records', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 500, 'total' => 0]]))
            ->on('GET', '/api/v1/zones/9/dnssec', FakeApi::json(422, ['ok' => false, 'error' => 'Zone has no provider.', 'code' => 422]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['nameservers' => []]]));

        $out = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('do-record-update');

        $this->assertSame('templates/client/zone-records', $out['templatefile']);
        $this->assertSame([], $api->callsTo('GET', '/api/v1/zones/9/records/5'), 'no separate ownership GET of the record');
        $this->assertCount(1, $api->callsTo('PATCH', '/api/v1/zones/9/records/5'));
        // zone (1) + PATCH (1) + records (1) + dnssec (1) + nameservers (1) = 5, was 7; and
        // since v1.10.0 the customer's limits (1, cached for a minute) for "11 of 100".
        // And once an hour or a quarter of an hour (cached; this test has no cache): does this
        // PanelDNS have a history and redirects, and the certificates and lookups of the zone.
        $this->assertCount(10, $api->calls);
        $this->assertCount(1, $api->callsTo('GET', '/api/v1/zones/9'), 'the zone is read once');
        $this->assertCount(1, $api->callsTo('GET', '/api/v1/sub-clients/42/summary'));
    }

    public function test_mutations_require_post(): void
    {
        self::startSession();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = ['zone_id' => '9'];

        $api = (new FakeApi())->on('GET', '/api/v1/zones', fn (array $q) => self::zonePage(1, 0));
        $out = (new PanelDnsEmbeddedDnsManager($api, 42, ['serviceid' => 500]))->handle('do-zone-delete');

        $this->assertSame('templates/client/zones-list', $out['templatefile']);
        $this->assertSame([], $api->callsTo('DELETE', '/api/v1/zones/9'));
    }
}
