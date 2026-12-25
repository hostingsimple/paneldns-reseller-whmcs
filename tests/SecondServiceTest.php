<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Database\Capsule;

/**
 * SECOND-SERVICE-01 (v1.10.0): a second DNS service of the same WHMCS client. Here client 7
 * has service 41 with sub-client 12, and orders service 500 on the same server (4).
 *
 * @covers \PanelDnsResellerService
 */
final class SecondServiceTest extends TestCase
{
    private const LIST = '/api/v1/sub-clients';

    private FakeApi $api;
    /** @var list<array> tblhosting, joined with tblproducts */
    private array $services;
    /** @var list<array> the organisation's sub-clients */
    private array $accounts;
    private bool $saves = true;

    protected function setUp(): void
    {
        Capsule::reset();
        \WHMCS\Cache\Store::clear();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__local_api'] = $GLOBALS['__activity_log'] = [];
        $GLOBALS['__local_api_handler'] = WhmcsLocalApi::answer(...);

        $this->services = [self::service(41, ['dedicatedip' => '12']), self::service(500)];
        $this->accounts = [self::account(12)];
        Capsule::$handler = function (FakeQuery $q, string $op) {
            if ($q->baseTable() !== 'tblhosting') return null;
            if ($op === 'update') {
                if (!$this->saves) throw new \RuntimeException('db');
                foreach ($this->services as &$s) if ($s['id'] === (int) $q->whereValue('id')) $s = $q->arg + $s;
                return 1;
            }
            if ($op !== 'get') return $op === 'value' ? '' : null;
            $rows = array_filter($this->services, static function (array $s) use ($q): bool {
                foreach ($q->wheres as [$col, $is, $v]) {
                    $has = $s[(string) preg_replace('/^.*\./', '', $col)] ?? null;
                    if (!match ($is) { '=' => $has == $v, '!=' => $has != $v, 'in' => in_array($has, $v, true), default => false }) return false;
                }
                return true;
            });
            return array_map(static fn (array $s) => (object) $s, array_values($rows));
        };

        $this->api = (new FakeApi())
            ->on('GET', '/api/v1/licence-status', FakeApi::json(200, ['ok' => true, 'data' => ['sub_status' => 'active', 'modules_unlocked' => ['whmcs-reseller'], 'expires_at' => null]]))
            ->on('GET', '/api/v1/legal-version', FakeApi::json(200, ['ok' => true, 'version' => '2026-04-01']))
            ->on('GET', '/api/v1/summary', FakeApi::json(200, ['ok' => true, 'data' => ['org' => ['id' => 3, 'slug' => 'acme'], 'links' => ['portal' => 'https://dns.acme.test/portal']]]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['nameservers' => ['ns1.acme.test']]]))
            ->on('GET', self::LIST, fn (array $q) => FakeApi::json(200, ['ok' => true, 'data' => array_values(array_filter($this->accounts,
                static fn ($a) => stripos($a['name'], $q['search'] ?? '') !== false || $a['email'] === ($q['search'] ?? ''))), 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 1]]))
            ->on('GET', self::LIST . '/12', fn () => FakeApi::json(200, ['ok' => true, 'data' => $this->accounts[0]]))
            ->on('POST', self::LIST, function (array $q, ?array $b) {
                if (isset($b['email'])) return FakeApi::json(422, ['message' => 'The email has already been taken.', 'errors' => ['email' => ['The email has already been taken.']]]);
                $this->accounts[] = $new = self::account(77, ['name' => $b['name'], 'same_client_as_sub_client_id' => 12]);
                return FakeApi::json(201, ['ok' => true, 'data' => $new]);
            })
            ->on('PATCH', self::LIST . '/77', FakeApi::json(200, ['ok' => true, 'data' => []]));
        $api = $this->api;
        PanelDnsResellerService::$apiFactory = fn () => $api;
    }

    protected function tearDown(): void
    {
        PanelDnsResellerService::$apiFactory = null;
        Capsule::reset();
        \WHMCS\Cache\Store::clear();
        unset($GLOBALS['__local_api_handler']);
    }

    private static function service(int $id, array $with = []): array
    {
        return $with + ['id' => $id, 'userid' => 7, 'server' => 4, 'hostname' => 'paneldns.test', 'servertype' => PanelDnsResellerHooks::SERVERTYPES[0], 'domainstatus' => 'Active', 'dedicatedip' => '', 'notes' => ''];
    }

    private static function account(int $id, array $with = []): array
    {
        return $with + ['id' => $id, 'org_id' => 3, 'name' => 'Jane Doe', 'email' => 'jane@example.com', 'same_client_as_sub_client_id' => null, 'status' => 'active'];
    }

    private function create(array $over = []): string
    {
        $own = array_values(array_filter($this->services, static fn ($s) => $s['id'] === 500))[0];
        return PanelDnsResellerService::run('createAccount', $over + [
            'serviceid' => 500, 'userid' => 7, 'serverid' => 4, 'serverhostname' => 'paneldns.test', 'serversecure' => true,
            'configoption1' => '5', 'configoption2' => '100', 'configoption3' => 'on', 'model' => (object) $own,
            'clientsdetails' => ['firstname' => 'Jane', 'lastname' => 'Doe', 'email' => 'jane@example.com'],
        ]);
    }

    /** @return list<array> what was sent to make a second account */
    private function made(): array
    {
        return array_values(array_filter(array_column($this->api->callsTo('POST', self::LIST), 'body'), static fn ($b) => !isset($b['email'])));
    }

    private function storedId(): string
    {
        return (string) array_values(array_filter($this->services, static fn ($s) => $s['id'] === 500))[0]['dedicatedip'];
    }

    private function mail(): array
    {
        foreach ($GLOBALS['__local_api'] as [$command, $vars]) if ($command === 'SendEmail') return $vars['customvars'];
        return [];
    }

    public function test_the_same_client_gets_a_second_account(): void
    {
        $this->assertSame('success', $this->create());
        $this->assertSame([[
            'name' => 'Jane Doe (service #500)', 'same_client_as_sub_client_id' => 12, 'zone_limit' => 5, 'max_records' => 100,
            'status' => 'active', 'terms_acknowledged' => true, 'terms_version' => '2026-04-01',
        ]], $this->made(), 'no email, no password');
        $this->assertSame('77', $this->storedId());
        $this->assertSame('12', $this->services[0]['dedicatedip'], 'the first service keeps its own');
        $this->assertSame([], $this->api->callsTo('PATCH', self::LIST . '/12'));
    }

    public function test_its_welcome_email_says_nothing_about_signing_in_elsewhere(): void
    {
        $this->create();
        $mail = $this->mail();
        $this->assertStringContainsString('action=productdetails&id=500', $mail['dns_manage_url']);
        foreach (['dns_portal_url', 'paneldns_portal_url', 'portal_url'] as $field) $this->assertSame('', $mail[$field]);

        // Sent again later: PanelDNS says that it is a second service.
        $params = ['serviceid' => 500, 'userid' => 7, 'serverhostname' => 'paneldns.test', 'model' => (object) ['dedicatedip' => '77']];
        foreach ([[12, ''], [null, 'https://dns.acme.test/portal']] as [$of, $portal]) {
            $GLOBALS['__local_api'] = [];
            $this->api->on('GET', self::LIST . '/77', FakeApi::json(200, ['ok' => true, 'data' => self::account(77, ['same_client_as_sub_client_id' => $of])]));
            $this->assertSame('success', PanelDnsResellerService::run('resendWelcome', $params));
            $this->assertSame($portal, $this->mail()['dns_portal_url']);
        }
        $this->assertFalse(function_exists('paneldnsreseller_ChangePassword'));
    }

    /** @dataProvider notTheSame */
    public function test_the_whmcs_client_decides_and_never_the_email(array $other, array $params = []): void
    {
        $this->services[0] = $other + $this->services[0];
        $msg = $this->create($params);
        $this->assertNotSame('success', $msg);
        $this->assertStringContainsString('#12', $msg, 'the message of a duplicate email, as before');
        $this->assertSame([], $this->made());
        $this->assertSame('', $this->storedId());
    }

    public static function notTheSame(): array
    {
        return [
            'another client with this email' => [['userid' => 8]],
            'on another server'              => [['server' => 5]],
            'another module'                 => [['servertype' => 'cpanel']],
            'an ended service'               => [['domainstatus' => 'Terminated']],
            'no account stored'              => [['dedicatedip' => '']],
            'not an id'                      => [['dedicatedip' => '12abc']],
            'no server in the request'       => [[], ['serverid' => 0]],
            'no client in the request'       => [[], ['userid' => 0]],
        ];
    }

    public function test_an_older_paneldns_answers_as_before(): void
    {
        unset($this->accounts[0]['same_client_as_sub_client_id']);
        $this->assertStringContainsString('one sub-client per email', $this->create());
        $this->assertSame([], $this->made());
    }

    public function test_a_first_account_paneldns_will_not_use_is_reported_as_before(): void
    {
        $post = fn (array $q, ?array $b) => isset($b['email'])
            ? FakeApi::json(422, ['message' => 'taken', 'errors' => ['email' => ['taken']]])
            : FakeApi::json(422, ['ok' => false, 'error' => 'That sub-client cannot be used.', 'reason' => 'same_client_unavailable']);
        $this->api->on('POST', self::LIST, $post);
        $this->assertStringContainsString('sub-client #12', $this->create());
        $this->assertSame('', $this->storedId());
    }

    public function test_after_an_unclear_answer_the_account_is_found_again(): void
    {
        $post = 0;
        $this->api->on('POST', self::LIST, function (array $q, ?array $b) use (&$post) {
            if (isset($b['email'])) return FakeApi::json(422, ['message' => 'taken', 'errors' => ['email' => ['taken']]]);
            $post++;
            $this->accounts[] = self::account(77, ['name' => $b['name'], 'same_client_as_sub_client_id' => 12]);
            return FakeApi::json(502, 'gateway'); // it was made, but we do not hear so
        });
        $this->assertStringContainsString('Run Create again', $this->create());
        $this->assertSame('', $this->storedId());

        $this->assertSame('success', $this->create());
        $this->assertSame(1, $post, 'no duplicate');
        $this->assertSame('77', $this->storedId());
        $this->assertSame(['status' => 'active', 'zone_limit' => 5, 'max_records' => 100], $this->api->callsTo('PATCH', self::LIST . '/77')[0]['body']);
    }

    /** @dataProvider otherAccounts */
    public function test_only_an_unused_account_of_this_service_is_taken(array $account, array $service = []): void
    {
        $this->accounts[] = self::account(88, $account);
        if ($service !== []) $this->services[] = self::service(60, $service);
        $this->assertSame('success', $this->create());
        $this->assertCount(1, $this->made());
        $this->assertSame('77', $this->storedId());
    }

    public static function otherAccounts(): array
    {
        $ours = ['name' => 'Jane Doe (service #500)', 'same_client_as_sub_client_id' => 12];
        return [
            'of another customer'  => [['same_client_as_sub_client_id' => 13] + $ours],
            'a first account'      => [['same_client_as_sub_client_id' => null] + $ours],
            'of another service'   => [['name' => 'Jane Doe (service #5001) (service #500) x'] + $ours],
            'on a WHMCS service'   => [$ours, ['dedicatedip' => '88']],
            'on an ended service'  => [$ours, ['dedicatedip' => '88', 'domainstatus' => 'Terminated', 'userid' => 9, 'server' => 6, 'hostname' => 'other.test']],
        ];
    }

    public function test_a_third_service_belongs_to_the_first_account(): void
    {
        $this->services[0]['dedicatedip'] = '13'; // itself a second service of sub-client 12
        $this->accounts[] = self::account(13, ['same_client_as_sub_client_id' => 12]);
        $this->accounts[] = self::account(77, ['name' => 'Jane Doe (service #500)', 'same_client_as_sub_client_id' => 12]);
        $this->api->on('GET', self::LIST . '/13', fn () => FakeApi::json(200, ['ok' => true, 'data' => $this->accounts[1]]));
        $this->assertSame('success', $this->create());
        $this->assertSame([], $this->made(), 'the account an earlier attempt made');
        $this->assertSame('77', $this->storedId());
    }

    public function test_nothing_is_made_when_paneldns_cannot_be_asked(): void
    {
        $this->api->on('GET', self::LIST, FakeApi::json(502, 'gateway'));
        $this->assertStringContainsString('Nothing was made.', $this->create());
        $this->assertSame([], $this->made());
        $this->api->on('GET', self::LIST . '/12', FakeApi::json(502, 'gateway'));
        $this->assertStringContainsString('Run Create again', $this->create());
        $this->assertSame([], $this->made());
    }

    public function test_an_id_that_cannot_be_saved_is_told_to_staff(): void
    {
        $this->saves = false;
        $this->assertStringContainsString("Enter 77 in this service's Dedicated IP field", $this->create());
        $this->assertSame([], $this->mail());
    }

    public function test_a_long_name_still_ends_in_the_service_number(): void
    {
        $this->create(['clientsdetails' => ['firstname' => str_repeat('é', 200), 'lastname' => '', 'email' => 'jane@example.com']]);
        $name = $this->made()[0]['name'];
        $this->assertSame(128, mb_strlen($name));
        $this->assertStringEndsWith(' (service #500)', $name);
    }

    public function test_an_email_finds_the_first_account_not_a_later_one(): void
    {
        $api = (new FakeApi())->on('GET', self::LIST, FakeApi::json(200, ['ok' => true, 'meta' => ['page' => 1, 'per_page' => 50, 'total' => 2],
            'data' => [self::account(77, ['same_client_as_sub_client_id' => 12]), self::account(12)]]));
        $this->assertSame(12, $api->findSubClientByEmail('jane@example.com')['sub_client']['id']);
    }

    public function test_staff_see_that_it_is_a_second_service(): void
    {
        $this->api->on('GET', self::LIST . '/77/summary', FakeApi::json(200, ['ok' => true, 'data' => ['sub_client' => self::account(77, ['same_client_as_sub_client_id' => 12])]]));
        $tab = StaffCard::read(PanelDnsResellerService::adminServicesTabFields(['serviceid' => 500, 'model' => (object) ['dedicatedip' => '77']])['PanelDNS']);
        $this->assertStringContainsString('sub-client #12', $tab['Second service']);
    }
}
