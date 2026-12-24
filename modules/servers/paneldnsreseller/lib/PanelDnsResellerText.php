<?php

/**
 * CLIENT-TEXT-01 (v1.10.0): the words a customer reads.
 *
 * The client area is the reseller's own shop, so nothing a customer sees names the
 * service behind it, and the API's messages (written for the reseller: "sub-client",
 * "zone", "organisation", "scope") are put into the customer's words. A message that is
 * not known and uses such words is replaced by a general line; the original always goes
 * to the module log. Templates escape everything, so nothing here is HTML.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

class PanelDnsResellerText
{
    const MSG_REFUSED = 'We could not make this change. Check what you entered, or contact support.';
    const MSG_BUSY    = 'That was a lot of requests in a short time. Please wait a minute and try again.';
    const MSG_PAUSED  = 'DNS changes are paused for this domain right now. Please contact support.';
    const MSG_LOCKED  = 'This record is locked and cannot be changed here. Contact support if you need it changed.';

    /** Record types offered for a new record, the common ones first (D2). */
    const RECORD_TYPES = [
        'A'     => 'Points a name to an IPv4 address, such as your website.',
        'AAAA'  => 'Points a name to an IPv6 address.',
        'CNAME' => 'Makes a name follow another name, such as www to your website.',
        'ALIAS' => 'Points the domain itself to another name, where a CNAME is not allowed.',
        'MX'    => 'Says which server receives your email.',
        'TXT'   => 'Holds text, such as a code that proves you own the domain, or email settings.',
        'NS'    => 'Hands part of the domain to other nameservers.',
        'SRV'   => 'Tells apps where to find a service, such as chat or calls.',
        'CAA'   => 'Says who may issue security certificates for the domain.',
        'HTTPS' => 'Tells browsers how to connect to a website.',
        'PTR'   => 'Maps an address back to a name.',
        'TLSA'  => 'Ties a certificate to a service.',
        'SSHFP' => 'Publishes the fingerprint of an SSH server key.',
        'NAPTR' => 'Rewrites names for phone and messaging services.',
    ];

    /** An example value per type, shown under the Value field. */
    const RECORD_EXAMPLES = [
        'A'     => '203.0.113.10',
        'AAAA'  => '2001:db8::10',
        'CNAME' => 'shop.example.com',
        'ALIAS' => 'shop.example.com',
        'MX'    => 'mail.example.com',
        'TXT'   => 'v=spf1 include:example.com ~all',
        'NS'    => 'ns1.example.com',
        'SRV'   => '5 5060 sip.example.com (weight, port, server)',
        'CAA'   => '0 issue "letsencrypt.org"',
        'HTTPS' => '1 . alpn="h2,h3"',
        'PTR'   => 'host.example.com',
        'TLSA'  => '3 1 1 followed by the certificate hash',
        'SSHFP' => '4 2 followed by the key hash',
        'NAPTR' => '100 10 "u" "E2U+sip" "!^.*$!sip:info@example.com!" .',
    ];

    /** RECORD-FORM-01: what the value of a type is; "Value" for the others. */
    const VALUE_LABELS = [
        'A' => 'IPv4 address', 'AAAA' => 'IPv6 address', 'CNAME' => 'Points to', 'ALIAS' => 'Points to', 'MX' => 'Mail server',
        'TXT' => 'Text', 'NS' => 'Nameserver', 'SRV' => 'Value', 'CAA' => 'Value', 'HTTPS' => 'Value', 'PTR' => 'Points to',
        'TLSA' => 'Value', 'SSHFP' => 'Value', 'NAPTR' => 'Value',
    ];

    /** RECORD-FORM-01: an example name per type. */
    const NAME_EXAMPLES = [
        'A' => 'www', 'AAAA' => 'www', 'CNAME' => 'www', 'ALIAS' => '@', 'MX' => 'news', 'TXT' => '_dmarc', 'NS' => 'office',
        'SRV' => '_sip._tcp', 'CAA' => 'www', 'HTTPS' => 'www', 'PTR' => '10', 'TLSA' => '_443._tcp.www', 'SSHFP' => 'server', 'NAPTR' => 'sip',
    ];

    /**
     * RECORD-LOCK-01: types whose records keep their type when they are edited: the form
     * cannot create them, or (ALIAS) another type cannot become one.
     */
    const KEEP_TYPES = ['ALIAS', 'DS', 'DNAME', 'HINFO', 'LOC', 'SPF', 'SOA'];

    /** The types with a separate priority. */
    const PRIORITY_TYPES = ['MX', 'SRV'];

    /** Words that belong to the API or the reseller, never to a customer. */
    const JARGON = '/panel\s*dns|sub-?client|organi[sz]ation|\borg\b|scope|token|\bapi\b|provider|platform|reseller|tenant|bearer|unauthenticated|unauthorized|quota|\bHTTP\b/i';

    /**
     * A known API message => what the customer reads. `$1`… are taken from the match.
     *
     * @var array<string,string>
     */
    const MESSAGES = [
        '/sub-client zone limit reached\s*\(\d+\/(\d+)\)/i' => 'You have used all $1 domains in your plan. Upgrade to add more.',
        '/sub-client zone limit/i'                          => 'You have used all the domains in your plan. Upgrade to add more.',
        // The reseller's own plan is full: the customer cannot fix that by upgrading.
        '/zone limit reached/i'                             => 'We cannot add another domain right now. Please contact support.',
        '/record limit.*?\((\d+) records/i'                 => 'A domain can have up to $1 records in your plan. Delete some you no longer need, or upgrade.',
        '/record limit/i'                                   => 'This domain has reached the number of records in your plan. Delete some you no longer need, or upgrade.',
        "/record type '([A-Z0-9]{1,12})' is not allowed/i"  => '$1 records are not available for this domain.',
        '/ALIAS records are not available/i'                => 'ALIAS records are not available for this domain. Use A or AAAA records instead.',
        '/ALIAS records can.t be used on a DNSSEC/i'        => 'ALIAS records cannot be used while DNSSEC is on for this domain.',
        '/has ALIAS records/i'                              => 'This domain has ALIAS records, which do not work with DNSSEC. Replace them with A or AAAA records first.',
        '/protected|read-?only/i'                           => self::MSG_LOCKED,
        '/suspended|frozen|freeze/i'                        => self::MSG_PAUSED,
        '/need approval/i'                                  => 'Changes to your DNS need approval, so a file cannot be imported. Add the records one at a time instead.',
        '/similar name is being created/i'                  => 'A similar name is being added right now. Please try again in a moment.',
        '/is not permitted|public suffix|reverse zones|shared .*nameservers|classless reverse/i'
                                                            => 'This name cannot be added here. Contact support if you need it.',
        '/dnssec is not available/i'                        => 'DNSSEC is not available for this domain.',
        '/no provider|provider not found/i'                 => 'This domain is saved but not live yet, so this cannot be done. Please contact support.',
        '/contains no records/i'                            => 'That file has no records to import.',
        '/MX records require a priority/i'                  => 'MX records need a priority, for example 10.',
        '/server not found/i'                               => 'We cannot add this domain right now. Please contact support.',
    ];

    /** The customer's words for a 4xx API answer. $resp as returned by PanelDnsResellerApi. */
    public static function forApiError(array $resp, string $fallback = self::MSG_REFUSED): string
    {
        $status = (int) ($resp['status'] ?? 0);
        if ($status === 429) {
            $wait = (int) ($resp['retry_after'] ?? 0);
            return $wait > 0 && $wait < 60
                ? "That was a lot of requests in a short time. Please wait {$wait} seconds and try again."
                : self::MSG_BUSY;
        }

        // PanelDNS escapes the value it quotes for HTML; the templates escape once more.
        $msg = trim(html_entity_decode((string) ($resp['error'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if (self::isDuplicateRecord($resp)) {
            return 'This domain already has that record.';
        }
        foreach (self::MESSAGES as $pattern => $text) {
            if (preg_match($pattern, $msg, $m) === 1) {
                return str_replace('$1', $m[1] ?? '', $text);
            }
        }
        if ($status === 404) {
            return 'We could not find that. It may have been deleted already.';
        }
        if ($msg === '' || $status === 401 || $status === 403 || preg_match(self::JARGON, $msg) === 1) {
            return $fallback !== '' ? $fallback : self::MSG_REFUSED;
        }

        // What is left is about what was typed ("'x' is not a valid IPv4 address."). The
        // form calls it Value, not content, and a domain, not a zone.
        $msg = (string) preg_replace(
            ['/\bRecord content\b/', '/\bRecord name\b/', '/\bcontent must\b/', '/\bzone file\b/i', '/\bzone\b/', '/\bZone\b/'],
            ['The value', 'The name', 'value must', 'file', 'domain', 'Domain'],
            $msg
        );
        return mb_substr($msg, 0, 256);
    }

    private static function isDuplicateRecord(array $resp): bool
    {
        if ((int) ($resp['status'] ?? 0) !== 422 || !is_string($resp['raw_body'] ?? null)) return false;
        $body = json_decode($resp['raw_body'], true);
        return is_array($body) && ($body['reason'] ?? null) === 'duplicate_record';
    }

    /**
     * What a domain's status means and what to do (D4). '' for a domain that is fine.
     *
     * @return array{label:string, help:string}
     */
    public static function zoneStatus(string $status): array
    {
        return match (strtolower($status)) {
            'active'                  => ['label' => 'Active', 'help' => ''],
            'provisioning', 'pending' => ['label' => 'Being set up', 'help' => 'This normally takes a few minutes. If it has not finished in an hour, contact support.'],
            'suspended'               => ['label' => 'Paused', 'help' => 'You cannot change this domain right now. Contact support to find out why.'],
            'deleted'                 => ['label' => 'Being removed', 'help' => 'No action is needed.'],
            default                   => ['label' => 'Needs attention', 'help' => 'Something is wrong with this domain. Contact support and give them its name.'],
        };
    }

    /** Why a record cannot be changed here; '' when it can (RECORD-LOCK-01). */
    public static function recordLock(array $record): string
    {
        if (!empty($record['read_only'])) {
            return match ((string) ($record['read_only_reason'] ?? '')) {
                'geo', 'geoproximity', 'latency', 'weighted', 'failover', 'lua'
                        => 'This record is set by a routing rule. Contact support to change it.',
                default => 'This record is managed for you. Contact support to change it.',
            };
        }
        if (!empty($record['is_protected'])) {
            return strtoupper((string) ($record['type'] ?? '')) === 'NS'
                ? 'Your domain needs this record to work, so it is locked.'
                : 'This record is locked. Contact support to change it.';
        }
        return '';
    }

    /**
     * A date from the API (ISO 8601, UTC) in the reseller's Client Date Format, with
     * WHMCS's own helper: https://developers.whmcs.com/advanced/date-functions/
     *
     * @param bool $client false: the staff's own date format, for the admin area
     */
    public static function date(?string $iso, bool $client = true): string
    {
        $iso = trim((string) $iso);
        if ($iso === '') return '';
        try {
            $d = (new \DateTimeImmutable($iso, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        } catch (\Throwable $e) {
            return '';
        }
        if (function_exists('fromMySQLDate')) {
            $out = fromMySQLDate($d->format('Y-m-d H:i:s'), true, $client);
            if (is_string($out) && $out !== '') return $out;
        }
        return $d->format('j M Y, g:i a');
    }
}
