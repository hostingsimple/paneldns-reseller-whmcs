<?php

use PHPUnit\Framework\TestCase;
use WHMCS\Authentication\CurrentUser;
use WHMCS\Database\Capsule;

/** A customer (WHMCS client 7, sub-client 42, service 500) with the domain example.com (zone 9), on the DNS pages. */
abstract class DnsPageCase extends TestCase
{
    protected const RECORDS = '/api/v1/zones/9/records';

    protected FakeApi $api;
    /** @var list<string> */
    protected array $redirects = [];
    /** @var list<array> the zone's records; POST and DELETE change them like PanelDNS would */
    protected array $records = [];
    protected array $zone = [];
    /** @var list<object> tbldomains */
    protected array $domains = [];
    /** @var array<string,array|\Closure> WHMCS API answers */
    protected array $whmcs = [];
    /** @var array<string,array|false> "name TYPE" => dns_get_record() rows */
    protected array $dns = [];
    /** @var list<string> the DNS questions asked */
    protected array $asked = [];

    protected function setUp(): void
    {
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
        PanelDnsResellerApi::resetRateLimitState();
        $GLOBALS['__module_log'] = $GLOBALS['__activity_log'] = $GLOBALS['__local_api'] = [];
        $_SESSION = ['paneldns_csrf_500' => 'tok'];
        $_GET = $_POST = $_REQUEST = [];
        CurrentUser::signIn(1, 7, 1); // the account owner

        $this->zone    = ['id' => 9, 'name' => 'example.com', 'sub_client_id' => 42, 'status' => 'active', 'provider_id' => 3, 'nameservers' => ['ns1.acme.test', 'ns2.acme.test']];
        $this->records = [['id' => 1, 'name' => '@', 'type' => 'NS', 'content' => 'ns1.acme.test', 'ttl' => 3600, 'is_protected' => true, 'comment' => null]];
        $this->domains = [(object) ['id' => 70, 'userid' => 7, 'domain' => 'example.com', 'status' => 'Active']];
        $this->whmcs   = ['DomainGetNameservers' => ['result' => 'success', 'ns1' => 'NS1.old.test', 'ns2' => 'ns2.old.test', 'ns3' => '', 'ns4' => '', 'ns5' => '']];

        Capsule::$handler = function (FakeQuery $q, string $op) {
            if ($q->baseTable() !== 'tbldomains' || $op !== 'get') return null;
            return array_values(array_filter($this->domains, static function (object $d) use ($q): bool {
                foreach ($q->wheres as [$col, $is, $v]) {
                    if ($is === '=' && ($d->{$col} ?? null) != $v) return false;
                    if ($is === 'in' && !in_array($d->{$col} ?? null, $v, true)) return false;
                }
                return true;
            }));
        };
        $GLOBALS['__local_api_handler'] = function (string $command, array $vars) {
            $answer = $this->whmcs[$command] ?? ['result' => 'success'];
            return $answer instanceof \Closure ? $answer($vars) : $answer;
        };
        PanelDnsResellerLookup::$resolver = function (string $name, string $type) {
            $this->asked[] = "{$name} {$type}";
            return $this->dns["{$name} {$type}"] ?? [];
        };
        PanelDnsEmbeddedDnsManager::$redirect = function (string $url): void { $this->redirects[] = $url; };

        $this->api = (new FakeApi())
            ->on('GET', '/api/v1/zones', fn () => self::listing([$this->zone], 50))
            ->on('GET', '/api/v1/zones/9', fn () => FakeApi::json(200, ['ok' => true, 'data' => $this->zone]))
            // Zone 8 is another customer's.
            ->on('GET', '/api/v1/zones/8', FakeApi::json(200, ['ok' => true, 'data' => ['id' => 8, 'name' => 'victim.com', 'sub_client_id' => 41, 'status' => 'active', 'provider_id' => 3, 'nameservers' => ['ns1.acme.test', 'ns2.acme.test']]]))
            ->on('GET', self::RECORDS, fn () => self::listing($this->records, 500))
            ->on('POST', self::RECORDS, function (array $q, ?array $body) {
                $this->records[] = ['id' => 100 + count($this->records)] + $body + ['priority' => null, 'comment' => null];
                return FakeApi::json(201, ['ok' => true, 'data' => end($this->records)]);
            })
            ->on('GET', '/api/v1/zones/9/dnssec', FakeApi::json(404, ['ok' => false, 'error' => 'x']))
            ->on('GET', '/api/v1/sub-clients/42/summary', FakeApi::json(200, ['ok' => true, 'data' => ['limits' => ['zones' => 5, 'records' => 100]]]))
            ->on('GET', '/api/v1/org/nameservers', FakeApi::json(200, ['ok' => true, 'data' => ['nameservers' => ['ns1.acme.test', 'ns2.acme.test']]]));
    }

    protected function tearDown(): void
    {
        PanelDnsEmbeddedDnsManager::$redirect = null;
        PanelDnsResellerLookup::$resolver = PanelDnsResellerLookup::$clock = null;
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_SEC_FETCH_SITE'], $GLOBALS['__local_api_handler']);
        $_SESSION = $_GET = $_POST = $_REQUEST = [];
        CurrentUser::reset();
        \WHMCS\Cache\Store::clear();
        Capsule::reset();
    }

    protected static function listing(array $rows, int $perPage): array
    {
        return FakeApi::json(200, ['ok' => true, 'data' => $rows, 'meta' => ['page' => 1, 'per_page' => $perPage, 'total' => count($rows)]]);
    }

    protected function get(string $action, array $query = ['zone' => '9'], array $params = []): string
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET  = $query;
        $_POST = [];
        return $this->html($action, $params);
    }

    /** A form with a good security code, unless $post brings its own. */
    protected function post(string $action, array $post = [], array $params = []): string
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET  = [];
        $_POST = $post + ['csrf' => $_SESSION['paneldns_csrf_500'], 'zone_id' => '9'];
        $this->redirects = [];
        return $this->html($action, $params);
    }

    private function html(string $action, array $params): string
    {
        $out = (new PanelDnsEmbeddedDnsManager($this->api, 42, $params + ['serviceid' => 500, 'userid' => 7]))->handle($action);
        $out['vars'] += ['ui_css' => '', 'ui_js' => ''];
        return (string) preg_replace('/\s+/', ' ', MiniSmarty::page($out));
    }

    protected static function dom(string $html): \DOMXPath
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8">' . $html);
        return new \DOMXPath($doc);
    }

    /** The values a browser would send for the form that posts to $action (disabled fields left out). */
    protected static function form(string $html, string $action): array
    {
        $x    = self::dom($html);
        $form = $x->query("//form[contains(@action, 'customAction={$action}#')]")->item(0);
        self::assertNotNull($form, "the page has the {$action} form");
        $out = [];
        foreach ($x->query('.//input[@name] | .//select[@name]', $form) as $el) {
            if ($el->hasAttribute('disabled') || $x->query('ancestor::fieldset[@disabled]', $el)->length > 0) continue;
            $type = $el->getAttribute('type');
            if (in_array($type, ['checkbox', 'radio'], true) && !$el->hasAttribute('checked')) continue;
            $value = $el->nodeName === 'select'
                ? ($x->query('./option[@selected]', $el)->item(0) ?? $x->query('./option', $el)->item(0))->getAttribute('value')
                : $el->getAttribute('value');
            $name = $el->getAttribute('name');
            if (str_ends_with($name, '[]')) $out[substr($name, 0, -2)][] = $value; else $out[$name] = $value;
        }
        return $out;
    }

    /** @return list<array> the bodies of the records that were sent to the API */
    protected function sent(string $method = 'POST', string $path = self::RECORDS): array
    {
        return array_column($this->api->callsTo($method, $path), 'body');
    }

    /** Every call that could have changed something in PanelDNS or at the registrar. */
    protected function changes(): array
    {
        return array_merge(
            array_values(array_filter($this->api->calls, static fn (array $c) => $c['method'] !== 'GET')),
            array_values(array_filter($GLOBALS['__local_api'] ?? [], static fn ($c) => str_contains((string) json_encode($c), 'DomainUpdateNameservers')))
        );
    }
}
