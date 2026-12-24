<?php

/**
 * RECORD-FORM-01 (v1.10.0): one DNS record as a customer enters it.
 *
 * payload() is the only way a record gets from a customer (the form, a copied record, an
 * email setup) to the API: it allows the listed types only and checks the value by type, so
 * a mistake is explained before PanelDNS is asked. PanelDNS checks everything again.
 *
 * GUIDED types have a field per part instead of one line of raw text; the raw line stays
 * possible for all of them.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

final class PanelDnsResellerRecord
{
    const TTL_DEFAULT = 3600;
    const NOTE_MAX    = 500;

    /**
     * The parts of a value, in the order they are written. `options` makes it a choice.
     * Their texts are lang/ keys: srv_weight, srv_weight_help, caa_tag_issue (LANG-01); an
     * option with a text here is a name that no language changes.
     * The numbers are those of RFC 2782 (SRV), RFC 8659 (CAA), RFC 6698 (TLSA) and
     * RFC 4255, 6594, 7479 (SSHFP).
     */
    const GUIDED = [
        'SRV' => [
            'weight' => ['default' => '0', 'pattern' => '/^\d{1,5}$/D', 'max' => 65535],
            'port'   => ['default' => '', 'pattern' => '/^\d{1,5}$/D', 'max' => 65535],
            'target' => ['default' => '', 'pattern' => '/^(\.|[A-Za-z0-9_]([A-Za-z0-9._-]{0,252}[A-Za-z0-9_])?\.?)$/D'],
        ],
        'CAA' => [
            'flags' => ['default' => '0', 'options' => ['0' => '', '128' => '']],
            'tag'   => ['default' => 'issue', 'options' => ['issue' => '', 'issuewild' => '', 'iodef' => '']],
            'value' => ['default' => '', 'pattern' => '/^[^"\x00-\x1F\x7F]{1,255}$/D'],
        ],
        'TLSA' => [
            'usage'    => ['default' => '3', 'options' => ['3' => '', '2' => '', '1' => '', '0' => '']],
            'selector' => ['default' => '1', 'options' => ['1' => '', '0' => '']],
            'matching' => ['default' => '1', 'options' => ['1' => '1: SHA-256', '2' => '2: SHA-512', '0' => '']],
            'data'     => ['default' => '', 'pattern' => '/^([0-9A-Fa-f]{2}){2,}$/D'],
        ],
        'SSHFP' => [
            'algorithm'   => ['default' => '4', 'options' => ['4' => 'Ed25519', '3' => 'ECDSA', '1' => 'RSA', '6' => 'Ed448', '2' => 'DSA']],
            'type'        => ['default' => '2', 'options' => ['2' => 'SHA-256', '1' => 'SHA-1']],
            'fingerprint' => ['default' => '', 'pattern' => '/^([0-9A-Fa-f]{40}|[0-9A-Fa-f]{64})$/D'],
        ],
    ];

    /**
     * What to send to the API for a record someone entered.
     *
     * @param array{type?:mixed, name?:mixed, content?:mixed, ttl?:mixed, priority?:mixed, note?:mixed} $in
     *   untrusted values; `content` is the whole value (see content() for the guided parts)
     * @throws \InvalidArgumentException with a message for the customer
     */
    public static function payload(array $in, bool $update = false): array
    {
        $text = static fn (string $k, string $default = ''): string => is_scalar($in[$k] ?? null) ? trim((string) $in[$k]) : $default;

        // SEC-M02: allowlist record types before forwarding to the API.
        $type = strtoupper($text('type', 'A'));
        // RECORD-LOCK-01: when editing, a type the form cannot change is left as it is: it
        // is not sent, and PATCH keeps what is not sent.
        $keepType = $update && in_array($type, PanelDnsResellerText::KEEP_TYPES, true);
        if (!$keepType && !isset(PanelDnsResellerText::RECORD_TYPES[$type])) {
            throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_type'));
        }
        $name    = $text('name', '@');
        $content = $text('content');
        if ($name === '') $name = '@'; // the form says: leave empty for the domain itself

        // FIX-M3/M4: validate name and content lengths and reject control characters.
        if (strlen($name) > 253 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_name'));
        }
        if ($content === '') {
            throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_value_empty'));
        }
        if (strlen($content) > 4096 || preg_match('/[\x00\r\n]/', $content)) {
            throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_value_long'));
        }
        $problem = $keepType && $type !== 'ALIAS' ? null : self::problem($type, $content);
        if ($problem !== null) throw new \InvalidArgumentException($problem);

        $ttl     = $text('ttl', (string) self::TTL_DEFAULT);
        $payload = [
            'name'     => $name,
            'type'     => $type,
            'content'  => $content,
            // FIX-M4: enforce minimum TTL of 60 seconds server-side (PanelDNS: 60–86400).
            'ttl'      => min(86400, max(60, (int) $ttl)),
        ];
        if ($keepType) unset($payload['type']);

        // Only MX and SRV have a priority; the form shows the field for those.
        if (in_array($type, PanelDnsResellerText::PRIORITY_TYPES, true)) {
            $priority = $text('priority');
            if (!ctype_digit($priority) || (int) $priority > 65535) {
                throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_priority', ['type' => $type]));
            }
            $payload['priority'] = (int) $priority;
        } elseif ($update && !$keepType) {
            // PRIORITY-CLEAR-01 (v1.10.0): PATCH keeps what is not sent, so an MX record
            // changed to another type kept its priority for good.
            $payload['priority'] = null;
        }

        // RECORD-NOTE-01: sent only when the form had the field.
        if (is_string($in['note'] ?? null)) {
            $note = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $in['note']));
            if (mb_strlen($note) > self::NOTE_MAX) {
                throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_note', ['max' => self::NOTE_MAX]));
            }
            if ($update || $note !== '') $payload['comment'] = $note !== '' ? $note : null;
        }
        return $payload;
    }

    /** What is wrong with a value of this type, for the customer; null when it looks right. */
    private static function problem(string $type, string $content): ?string
    {
        $host = static fn (string $v): bool => strlen(rtrim($v, '.')) <= 253 && !str_contains($v, '..')
            && preg_match('/^[A-Za-z0-9_]([A-Za-z0-9._-]*[A-Za-z0-9_])?\.?$/D', $v) === 1;
        $isIp = filter_var($content, FILTER_VALIDATE_IP) !== false;

        $ok = match ($type) {
            'A'     => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            'AAAA'  => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
            'CNAME', 'NS', 'PTR', 'MX' => $host($content) && !$isIp,
            'ALIAS' => $host($content) && !$isIp && str_contains(rtrim($content, '.'), '.'),
            'SRV', 'CAA', 'TLSA', 'SSHFP' => self::rawFits($type, $content),
            default => true,
        };
        if ($ok) return null;
        return match ($type) {
            'A'     => PanelDnsResellerLang::t('err_ipv4'),
            'AAAA'  => PanelDnsResellerLang::t('err_ipv6'),
            'CNAME', 'NS', 'PTR', 'MX', 'ALIAS' => $isIp
                ? PanelDnsResellerLang::t('err_not_a_name', ['type' => $type])
                : PanelDnsResellerLang::t('err_full_name'),
            default => PanelDnsResellerLang::t('err_incomplete', ['type' => $type, 'example' => PanelDnsResellerText::RECORD_EXAMPLES[$type]]),
        };
    }

    /** Whether one line of raw text has the form PanelDNS accepts for a guided type. */
    private static function rawFits(string $type, string $content): bool
    {
        return preg_match(match ($type) {
            'SRV'   => '/^\d{1,5}\s+\d{1,5}\s+(\.|[A-Za-z0-9._-]+)$/D',
            'CAA'   => '/^\d{1,3}\s+[A-Za-z0-9]+\s+"[^"]*"$/D',
            'TLSA'  => '/^[0-3]\s+[01]\s+[0-2]\s+[0-9A-Fa-f]{4,}$/D',
            'SSHFP' => '/^[1-46]\s+[12]\s+[0-9A-Fa-f]{40,128}$/D',
        }, $content) === 1;
    }

    /**
     * The parts of a stored value, for the guided fields; null when the fields cannot show
     * it (then the raw line is used).
     *
     * @return array<string,string>|null
     */
    public static function split(string $type, string $content): ?array
    {
        $parts = self::GUIDED[$type] ?? null;
        if ($parts === null) return null;

        $values = preg_split('/\s+/', trim($content), count($parts)) ?: [];
        if (count($values) !== count($parts)) return null;
        $out = array_combine(array_keys($parts), $values);
        if ($type === 'CAA') {
            if (preg_match('/^"([^"]*)"$/D', $out['value'], $m) !== 1) return null;
            $out['value'] = $m[1];
            $out['tag']   = strtolower($out['tag']);
        }
        try {
            self::join($type, $out);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
        return $out;
    }

    /**
     * One line of raw text from the guided fields.
     *
     * @param array<string,mixed> $values untrusted
     * @throws \InvalidArgumentException naming the field, for the customer
     */
    public static function join(string $type, array $values): string
    {
        $out = [];
        foreach (self::GUIDED[$type] as $key => $part) {
            $text = strtolower("{$type}_{$key}");
            $v = is_scalar($values[$key] ?? null) ? trim((string) $values[$key]) : '';
            if (isset($part['options'])) {
                if (!isset($part['options'][$v])) throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_choose', ['field' => PanelDnsResellerLang::t($text)]));
            } elseif ($v === '') {
                throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_fill', ['field' => PanelDnsResellerLang::t($text)]));
            } elseif (preg_match($part['pattern'], $v) !== 1 || (isset($part['max']) && (int) $v > $part['max'])) {
                throw new \InvalidArgumentException(PanelDnsResellerLang::t('err_field', ['field' => PanelDnsResellerLang::t($text)]) . ' ' . PanelDnsResellerLang::t($text . '_help'));
            }
            $out[$key] = $v;
        }
        if ($type === 'CAA') $out['value'] = '"' . $out['value'] . '"';
        return implode(' ', $out);
    }

    /** A TXT value as plain text: "a" "b" → ab. */
    public static function txt(string $content): string
    {
        $content = trim($content);
        if (preg_match('/^"(?:[^"\\\\]|\\\\.)*"(?:\s+"(?:[^"\\\\]|\\\\.)*")*$/Ds', $content) !== 1) return $content;
        preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/s', $content, $m);
        return (string) preg_replace('/\\\\(["\\\\])/', '$1', implode('', $m[1]));
    }

    /** A record name relative to the domain, lower-cased: '@', 'www', '*.shop'. */
    public static function relativeName(string $name, string $zone): string
    {
        $name = strtolower(rtrim(trim($name), '.'));
        $zone = strtolower(rtrim(trim($zone), '.'));
        if ($name === '' || $name === '@' || $name === $zone) return '@';
        return str_ends_with($name, '.' . $zone) ? substr($name, 0, -strlen($zone) - 1) : $name;
    }

    /** A value for comparing: host names without their last dot and in lower case, TXT as text. */
    public static function comparable(string $type, string $content): string
    {
        $content = trim($content);
        return match (strtoupper($type)) {
            'CNAME', 'MX', 'NS', 'PTR', 'SRV', 'ALIAS', 'CAA' => strtolower(rtrim((string) preg_replace('/\s+/', ' ', $content), '.')),
            'AAAA'       => ($bin = @inet_pton($content)) !== false ? bin2hex($bin) : strtolower($content),
            'TXT', 'SPF' => self::txt($content),
            default      => $content,
        };
    }

    /** An SPF record: only one is allowed at a name (RFC 7208, section 3.2). */
    public static function isSpf(string $type, string $content): bool
    {
        return in_array(strtoupper($type), ['TXT', 'SPF'], true) && preg_match('/^v=spf1(\s|$)/i', self::txt($content)) === 1;
    }

    /** A DMARC record: only one is allowed too (RFC 7489, section 6.6.3). */
    public static function isDmarc(string $type, string $content): bool
    {
        return strtoupper($type) === 'TXT' && preg_match('/^v=DMARC1\s*(;|$)/i', self::txt($content)) === 1;
    }
}
