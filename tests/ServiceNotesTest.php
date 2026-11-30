<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * NS-NOTES-02 (v1.9.8): the nameservers go into the module's own marked block in
 * tblhosting.notes; the admin's notes and the module's other markers are kept. Up to 1.9.7
 * writeNameserversToServiceNotes() overwrote the whole field.
 *
 * @covers \PanelDnsResellerService
 */
final class ServiceNotesTest extends TestCase
{
    private const BLOCK_AB = "[paneldns-nameservers]\nPanelDNS Nameservers:\nns1.a.test\nns2.a.test\n[/paneldns-nameservers]";

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__local_api'] = [];
    }

    protected function tearDown(): void
    {
        PanelDnsResellerService::$apiFactory = null;
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
    }

    private static function with(string $notes, array $ns = ['ns1.a.test', 'ns2.a.test']): string
    {
        return PanelDnsResellerService::withNameserverNotes($notes, $ns);
    }

    // ── withNameserverNotes() ──────────────────────────────────────────────────

    public function test_empty_notes_get_the_block_only(): void
    {
        $this->assertSame(self::BLOCK_AB, self::with(''));
    }

    public function test_the_admins_notes_are_kept_below_the_block(): void
    {
        $this->assertSame(self::BLOCK_AB . "\nCustomer prefers email.\nTicket #4411", self::with("Customer prefers email.\nTicket #4411"));
    }

    public function test_the_block_is_replaced_not_stacked(): void
    {
        $once  = self::with("Admin note");
        $twice = PanelDnsResellerService::withNameserverNotes($once, ['ns1.b.test', 'ns2.b.test']);

        $this->assertSame(1, substr_count($twice, '[paneldns-nameservers]'));
        $this->assertSame(1, substr_count($twice, 'PanelDNS Nameservers:'));
        $this->assertStringContainsString("ns1.b.test\nns2.b.test", $twice);
        $this->assertStringNotContainsString('ns1.a.test', $twice);
        $this->assertStringEndsWith("\nAdmin note", $twice);
        $this->assertSame($twice, PanelDnsResellerService::withNameserverNotes($twice, ['ns1.b.test', 'ns2.b.test']), 'idempotent');
    }

    public function test_a_block_the_admin_moved_below_their_notes_is_still_found(): void
    {
        $notes = "Admin note\n" . self::BLOCK_AB . "\nMore admin text";
        $out   = PanelDnsResellerService::withNameserverNotes($notes, ['ns9.c.test']);

        $this->assertSame(1, substr_count($out, 'PanelDNS Nameservers:'));
        $this->assertStringContainsString('Admin note', $out);
        $this->assertStringContainsString('More admin text', $out);
        $this->assertStringContainsString('ns9.c.test', $out);
    }

    public function test_the_unmarked_pre_1_9_8_block_is_replaced(): void
    {
        // Up to 1.9.7 the notes were the block alone; markers and admin text were added
        // after it later.
        $legacy = "PanelDNS Nameservers:\nns1.old.test\nns2.old.test\n[paneldns-grace:2026-12-01]\nrenewal\nexample.org is their other domain";
        $out    = self::with($legacy);

        $this->assertSame(1, substr_count($out, 'PanelDNS Nameservers:'));
        $this->assertStringNotContainsString('ns1.old.test', $out);
        $this->assertStringContainsString('[paneldns-grace:2026-12-01]', $out);
        $this->assertStringContainsString("renewal\nexample.org is their other domain", $out, 'admin lines that are not bare hostnames are kept');
        $this->assertSame('2026-12-01', PanelDnsResellerHooks::graceDeadline($out));
    }

    public function test_the_legacy_block_with_windows_line_endings_is_replaced(): void
    {
        // PHP_EOL on a Windows WHMCS host.
        $out = self::with("PanelDNS Nameservers:\r\nns1.old.test\r\nns2.old.test");
        $this->assertSame(self::BLOCK_AB, $out);
    }

    public function test_a_legacy_block_after_a_grace_marker_is_replaced(): void
    {
        $out = self::with("[paneldns-grace:2026-11-01]\nPanelDNS Nameservers:\nns1.old.test");
        $this->assertSame(self::BLOCK_AB . "\n[paneldns-grace:2026-11-01]", $out);
    }

    public function test_grace_and_drift_markers_survive_both_ways(): void
    {
        $notes = PanelDnsResellerHooks::withGraceMarker(self::with('Admin note'), '2027-01-31');
        $notes .= "\n" . PanelDnsResellerDriftSync::NOT_FOUND_MARKER;
        $out    = PanelDnsResellerService::withNameserverNotes($notes, ['ns1.z.test']);

        $this->assertSame('2027-01-31', PanelDnsResellerHooks::graceDeadline($out));
        $this->assertStringContainsString(PanelDnsResellerDriftSync::NOT_FOUND_MARKER, $out);
        $this->assertStringContainsString('Admin note', $out);
        $this->assertStringContainsString('ns1.z.test', PanelDnsResellerHooks::stripGraceMarker($out));
    }

    // ── CreateAccount ──────────────────────────────────────────────────────────

    public function test_create_account_keeps_the_existing_notes(): void
    {
        $api = (new FakeApi())
            ->on('GET', '/api/v1/licence-status', FakeApi::json(200, ['ok' => true, 'data' => [
                'format' => 1, 'sub_status' => 'active', 'modules_unlocked' => ['whmcs-reseller'], 'expires_at' => null,
            ]]))
            ->on('GET', '/api/v1/legal-version', FakeApi::json(200, ['ok' => true, 'version' => '2026-04-01']))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['effective' => ['ns1.platform.test', 'ns2.platform.test']]]))
            ->on('POST', '/api/v1/sub-clients', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 77]]));
        PanelDnsResellerService::$apiFactory = fn () => $api;

        Capsule::$handler = function (FakeQuery $q, string $op, $arg) {
            if ($q->baseTable() === 'tblhosting' && $op === 'value' && $arg === 'notes') {
                return "Migrated from the old panel on 2026-10-02.\n[paneldns-drift:not-found]";
            }
            return null;
        };

        $params = [
            'serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'password' => 'short', 'configoption1' => '5', 'configoption2' => '100', 'configoption3' => '',
            'clientsdetails' => ['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'jane@example.com'],
        ];
        $this->assertSame('success', PanelDnsResellerService::run('createAccount', $params));

        $writes = array_values(array_filter(
            Capsule::ops('update', 'tblhosting'),
            fn ($q) => is_array($q->arg) && array_key_exists('notes', $q->arg)
        ));
        $this->assertCount(1, $writes);
        $notes = $writes[0]->arg['notes'];
        $this->assertStringStartsWith("[paneldns-nameservers]\nPanelDNS Nameservers:\nns1.platform.test\nns2.platform.test\n[/paneldns-nameservers]", $notes);
        $this->assertStringContainsString('Migrated from the old panel on 2026-10-02.', $notes);
        $this->assertStringContainsString('[paneldns-drift:not-found]', $notes);
    }
}
