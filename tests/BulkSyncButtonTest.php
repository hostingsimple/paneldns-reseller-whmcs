<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * BULK-SYNC-01 (v1.10.0): Bulk Sync is a button WHMCS documents, for admins who may run
 * server commands, and gives each service the limits it was ordered with.
 *
 * Up to 1.9.9 it hung on a ServerCustomButtonArray function WHMCS does not call, so
 * nobody could start it, and it ignored order options and zone add-ons.
 *
 * @covers \PanelDnsResellerService
 */
final class BulkSyncButtonTest extends TestCase
{
    private FakeApi $api;
    /** @var list<object> */
    private array $services = [];

    protected function setUp(): void
    {
        Capsule::reset();
        \WHMCS\Cache\Store::clear();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__local_api'] = [];
        $GLOBALS['__activity_log'] = [];
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);
        $_SESSION['adminid'] = 1;
        WhmcsLocalApi::$answers = ['GetAdminDetails' => self::admin(1, 'List Clients,Perform Server Operations')];
        $this->api = (new FakeApi())
            ->on('GET', '/api/ping', FakeApi::json(200, ['ok' => true]))
            ->on('GET', '/api/v1/sub-clients', FakeApi::json(200, ['ok' => true, 'data' => [], 'meta' => ['page' => 1, 'per_page' => 100, 'total' => 0]]))
            ->on('POST', '/api/v1/sub-clients', FakeApi::json(201, ['ok' => true, 'data' => ['id' => 77]]));
        $api = $this->api;
        PanelDnsResellerService::$apiFactory = fn () => $api;
        Capsule::$handler = fn (FakeQuery $q, string $op) => $op === 'get' && $q->baseTable() === 'tblhosting' ? $this->services : null;
        $this->services = [$this->service(600)];
    }

    protected function tearDown(): void
    {
        PanelDnsResellerService::$apiFactory = null;
        WhmcsLocalApi::$answers = [];
        unset($GLOBALS['__local_api_handler'], $_SESSION['adminid']);
        Capsule::reset();
    }

    private static function admin(int $id, string $permissions): array
    {
        return ['result' => 'success', 'adminid' => $id, 'name' => 'x', 'allowedpermissions' => $permissions];
    }

    private function service(int $id, string $sub = ''): object
    {
        return (object) [
            'serviceid' => $id, 'userid' => 8, 'dedicatedip' => $sub, 'domainstatus' => 'Active', 'email' => "s{$id}@example.com",
            'firstname' => 'New', 'lastname' => 'Client', 'zone_limit' => '5', 'max_records' => '100',
        ];
    }

    private const PARAMS = ['serverid' => 1, 'serverhostname' => 'paneldns.test', 'serversecure' => true];

    public function test_it_is_a_button_whmcs_documents(): void
    {
        // https://developers.whmcs.com/provisioning-modules/custom-functions/
        $this->assertContains('bulkSync', paneldnsreseller_AdminCustomButtonArray());
        $this->assertTrue(function_exists('paneldnsreseller_bulkSync'));
        $this->assertFalse(function_exists('paneldnsreseller_ServerCustomButtonArray'), 'WHMCS never calls it');
        $this->assertFalse(function_exists('paneldnsreseller_ClientAreaCustomButtonArray'), 'not a customer action');
    }

    /** @dataProvider refusedProvider */
    public function test_only_an_admin_with_the_permission_can_run_it(?int $session, array $answer): void
    {
        if ($session === null) unset($_SESSION['adminid']); else $_SESSION['adminid'] = $session;
        WhmcsLocalApi::$answers['GetAdminDetails'] = $answer;

        $r = paneldnsreseller_bulkSync(self::PARAMS);

        $this->assertStringContainsString('Perform Server Operations', $r);
        $this->assertStringContainsString('Nothing was changed', $r);
        $this->assertSame([], $this->api->calls);
    }

    public static function refusedProvider(): array
    {
        $ok = self::admin(1, 'Perform Server Operations');
        return [
            'no admin session'        => [null, $ok],
            'permission not granted'  => [1, self::admin(1, 'List Clients')],
            'a similar name'          => [1, self::admin(1, 'Perform Server Operations Report')],
            'details of someone else' => [2, $ok],
            'WHMCS does not answer'   => [1, ['result' => 'error']],
        ];
    }

    public function test_order_options_and_addons_count_and_no_password_is_sent(): void
    {
        WhmcsLocalApi::$answers['GetClientsProducts'] = ['result' => 'success', 'products' => ['product' => [
            ['id' => 600, 'configoptions' => ['configoption' => [['id' => 1, 'option' => 'Zone Limit', 'type' => 'dropdown', 'value' => '20']]]],
        ]]];
        Capsule::$handler = fn (FakeQuery $q, string $op) => $op !== 'get' ? null : match ($q->baseTable()) {
            'tblhosting' => $this->services,
            'tblhostingaddons' => [(object) ['id' => 9, 'name' => 'Acme DNS +10 Zones', 'status' => 'Active']],
            default => null,
        };

        $summary = paneldnsreseller_bulkSync(self::PARAMS);

        $body = $this->api->callsTo('POST', '/api/v1/sub-clients')[0]['body'];
        $this->assertSame(30, $body['zone_limit'], '20 ordered + 10 from the add-on');
        $this->assertSame(100, $body['max_records']);
        $this->assertArrayNotHasKey('password', $body);
        $this->assertStringContainsString('Created: 1', $summary);
        $this->assertStringContainsString('Bulk Sync on server #1', implode("\n", $GLOBALS['__activity_log']));
    }

    public function test_a_service_whose_order_options_cannot_be_read_is_left_alone(): void
    {
        WhmcsLocalApi::$answers['GetClientsProducts'] = ['result' => 'error'];
        $this->assertStringContainsString('its order options could not be read', paneldnsreseller_bulkSync(self::PARAMS));
        $this->assertSame([], $this->api->callsTo('POST', '/api/v1/sub-clients'), 'no guess at the limits');
    }

    public function test_services_that_are_linked_do_not_use_up_the_run(): void
    {
        $this->services = array_map(fn (int $i) => $this->service($i, (string) $i), range(1, 300));
        $this->services[] = $this->service(600);
        paneldnsreseller_bulkSync(self::PARAMS);
        $this->assertCount(1, $this->api->callsTo('POST', '/api/v1/sub-clients'));
    }
}
