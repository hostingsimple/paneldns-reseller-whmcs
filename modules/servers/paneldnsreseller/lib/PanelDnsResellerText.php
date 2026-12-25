<?php

/**
 * CLIENT-TEXT-01 (v1.10.0): the words a customer reads.
 *
 * The client area is the reseller's own shop, so nothing a customer sees names the
 * service behind it, and the API's messages (written for the reseller: "sub-client",
 * "zone", "organisation", "scope") are put into the customer's words. A message that is
 * not known and uses such words is replaced by a general line; the original always goes
 * to the module log. Templates escape everything, so nothing here is HTML. The texts
 * themselves are in lang/ (LANG-01).
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

require_once __DIR__ . '/PanelDnsResellerLang.php';

class PanelDnsResellerText
{
    /** Record types offered for a new record, the common ones first (D2). */
    const RECORD_TYPES = ['A' => 1, 'AAAA' => 1, 'CNAME' => 1, 'ALIAS' => 1, 'MX' => 1, 'TXT' => 1, 'NS' => 1, 'SRV' => 1,
        'CAA' => 1, 'HTTPS' => 1, 'PTR' => 1, 'TLSA' => 1, 'SSHFP' => 1, 'NAPTR' => 1];

    /** @return array<string,string> each type and what it does, in the customer's language */
    public static function recordTypes(): array
    {
        $out = [];
        foreach (self::RECORD_TYPES as $type => $_) $out[$type] = PanelDnsResellerLang::t('type_' . strtolower($type));
        return $out;
    }

    /** An example value per type, shown under the Value field. */
    const RECORD_EXAMPLES = [
        'A'     => '203.0.113.10',
        'AAAA'  => '2001:db8::10',
        'CNAME' => 'shop.example.com',
        'ALIAS' => 'shop.example.com',
        'MX'    => 'mail.example.com',
        'TXT'   => 'v=spf1 include:example.com ~all',
        'NS'    => 'ns1.example.com',
        'SRV'   => '5 5060 sip.example.com',
        'CAA'   => '0 issue "letsencrypt.org"',
        'HTTPS' => '1 . alpn="h2,h3"',
        'PTR'   => 'host.example.com',
        'TLSA'  => '3 1 1 9f86d081884c7d65…',
        'SSHFP' => '4 2 9f86d081884c7d65…',
        'NAPTR' => '100 10 "u" "E2U+sip" "!^.*$!sip:info@example.com!" .',
    ];

    /** RECORD-FORM-01: what the value of a type is; "Value" for the others. @return array<string,string> */
    public static function valueLabels(): array
    {
        $keys = ['A' => 'value_ipv4', 'AAAA' => 'value_ipv6', 'CNAME' => 'value_points_to', 'ALIAS' => 'value_points_to',
            'MX' => 'value_mail_server', 'TXT' => 'value_text', 'NS' => 'value_nameserver', 'PTR' => 'value_points_to'];
        $out = [];
        foreach (self::RECORD_TYPES as $type => $_) $out[$type] = PanelDnsResellerLang::t($keys[$type] ?? 'value');
        return $out;
    }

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
     * A known API message => the text the customer reads. A number or type in brackets in the
     * pattern becomes `:max` in the text.
     *
     * @var array<string,string>
     */
    const MESSAGES = [
        '/sub-client zone limit reached\s*\(\d+\/(\d+)\)/i' => 'api_domains_max',
        '/sub-client zone limit/i'                          => 'api_domains_full',
        // The reseller's own plan is full: the customer cannot fix that by upgrading.
        '/zone limit reached/i'                             => 'api_full',
        '/record limit.*?\((\d+) records/i'                 => 'api_records_max',
        '/record limit/i'                                   => 'api_records_full',
        "/record type '([A-Z0-9]{1,12})' is not allowed/i"  => 'api_type',
        '/ALIAS records are not available/i'                => 'api_alias',
        '/ALIAS records can.t be used on a DNSSEC/i'        => 'api_alias_dnssec',
        '/has ALIAS records/i'                              => 'api_has_alias',
        '/\bsecondary zone\b/i'                             => 'api_secondary',
        '/protected|read-?only/i'                           => 'locked',
        '/suspended|frozen|freeze/i'                        => 'paused',
        '/need approval/i'                                  => 'api_import_approval',
        '/similar name is being created/i'                  => 'api_similar',
        '/is not permitted|public suffix|reverse zones|shared .*nameservers|classless reverse/i'
                                                            => 'api_name',
        '/dnssec is not available/i'                        => 'api_no_dnssec',
        '/no provider|provider not found/i'                 => 'api_not_live',
        '/contains no records/i'                            => 'api_file_empty',
        '/MX records require a priority/i'                  => 'api_mx_priority',
        '/server not found/i'                               => 'cannot_add',
    ];

    /** The customer's words for a 4xx API answer. $resp as returned by PanelDnsResellerApi. */
    public static function forApiError(array $resp, ?string $fallback = null): string
    {
        $status = (int) ($resp['status'] ?? 0);
        if (PanelDnsResellerApi::isQueueFull($resp)) {
            return PanelDnsResellerLang::t('approval_full'); // QUEUE-FULL-01
        }
        if ($status === 429) {
            $wait = (int) ($resp['retry_after'] ?? 0);
            return $wait > 0 && $wait < 60
                ? PanelDnsResellerLang::t('busy_seconds', ['seconds' => $wait])
                : PanelDnsResellerLang::t('busy');
        }

        // PanelDNS escapes the value it quotes for HTML; the templates escape once more.
        $msg = trim(html_entity_decode((string) ($resp['error'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if (self::isDuplicateRecord($resp)) {
            return PanelDnsResellerLang::t('api_duplicate');
        }
        foreach (self::MESSAGES as $pattern => $text) {
            if (preg_match($pattern, $msg, $m) === 1) {
                return PanelDnsResellerLang::t($text, ['max' => $m[1] ?? '']);
            }
        }
        if ($status === 404) {
            return PanelDnsResellerLang::t('not_found');
        }
        // LANG-01: the API answers in English, so in another language the general line is used.
        if ($msg === '' || $status === 401 || $status === 403 || preg_match(self::JARGON, $msg) === 1 || !PanelDnsResellerLang::isEnglish()) {
            return ($fallback ?? '') !== '' ? $fallback : PanelDnsResellerLang::t('refused');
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
        [$key, $help, $tone] = match (strtolower($status)) {
            'active'                  => ['status_active', '', 'ok'],
            'provisioning', 'pending' => ['status_setup', 'status_setup_help', 'warn'],
            'suspended'               => ['status_paused', 'status_paused_help', 'mute'],
            'deleted'                 => ['status_removed', 'status_removed_help', 'mute'],
            default                   => ['status_attention', 'status_attention_help', 'bad'],
        };
        return ['label' => PanelDnsResellerLang::t($key), 'help' => PanelDnsResellerLang::t($help), 'tone' => $tone];
    }

    /** Why a record cannot be changed here; '' when it can (RECORD-LOCK-01). */
    public static function recordLock(array $record): string
    {
        if (!empty($record['read_only'])) {
            return PanelDnsResellerLang::t(match ((string) ($record['read_only_reason'] ?? '')) {
                'geo', 'geoproximity', 'latency', 'weighted', 'failover', 'lua' => 'lock_routing',
                default => 'lock_managed',
            });
        }
        if (!empty($record['is_protected'])) {
            return PanelDnsResellerLang::t(strtoupper((string) ($record['type'] ?? '')) === 'NS' ? 'lock_needed' : 'lock_protected');
        }
        return '';
    }

    /**
     * A date from the API (ISO 8601, UTC) in the reseller's Client Date Format, with
     * WHMCS's own helper: https://developers.whmcs.com/advanced/date-functions/
     *
     * @param bool $client false: the staff's own date format, for the admin area
     * @param bool $time   false: the day alone
     */
    public static function date(?string $iso, bool $client = true, bool $time = true): string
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
            $out = fromMySQLDate($d->format('Y-m-d H:i:s'), $time, $client);
            if (is_string($out) && $out !== '') return $out;
        }
        return $d->format($time ? 'Y-m-d H:i' : 'Y-m-d'); // no month name: this has no language
    }
}
