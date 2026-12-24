<?php

/**
 * PanelDnsResellerWelcomeMail — the "your DNS service is ready" email.
 *
 * Sent with WHMCS's SendEmail API (https://developers.whmcs.com/api-reference/sendemail/)
 * from an email template the reseller creates once; INSTALL.md has the text to paste.
 *
 * WELCOME-LINK-01 (v1.10.0): the link opens the service's page in WHMCS, where the login
 * button makes a fresh sign-in each time. Up to 1.9.9 the email carried a portal login
 * link that worked once and for 60 seconds, so it was dead before most people opened it.
 *
 * Merge fields (besides WHMCS's own product fields):
 *   - {$dns_manage_url}   — the service's page in the client area
 *   - {$dns_nameservers}  — the nameservers to set, one per line
 *   - {$dns_portal_url}   — the DNS portal's address (sign-in required)
 * The names used up to 1.9.9 (paneldns_login_url, paneldns_portal_url,
 * paneldns_nameservers, …) are still filled in, so an existing template keeps working.
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

if (!class_exists('PanelDnsResellerWelcomeMail', false)) {
class PanelDnsResellerWelcomeMail
{
    /** The email template's name in WHMCS (Email Templates, type Product). */
    const TEMPLATE_RESELLER = 'PanelDNS Reseller Welcome';

    /**
     * Send the welcome email for a service.
     *
     * @param array{nameservers?:string[], portal_url?:string, org_slug?:string, soa_email?:string} $context
     * @return string|null null when WHMCS accepted it, else what went wrong, for the admin
     */
    public static function send(int $serviceId, array $context = []): ?string
    {
        if ($serviceId <= 0 || !function_exists('localAPI')) {
            return 'The welcome email was not sent: WHMCS did not say which service it is for.';
        }

        $url = self::servicePageUrl($serviceId);
        if ($url === '') {
            return 'The welcome email was not sent: the WHMCS System URL (General Settings) could not be read.';
        }

        try {
            $result = localAPI('SendEmail', [
                'messagename' => self::TEMPLATE_RESELLER,
                'id'          => $serviceId,
                'customtype'  => 'product',
                // MERGE-VARS-01 (v1.9.3, as paneldns-whmcs): a plain array. The SendEmail
                // reference documents customvars as type array; its string form is
                // base64(serialize(...)), which WHMCS unserializes. An array avoids
                // serialize() entirely.
                'customvars'  => self::mergeFields($url, $context),
            ]);
        } catch (\Throwable $e) {
            // SEC-M9: class only — getMessage() may contain PII (client email, service ID).
            self::log('welcome mail exception: ' . get_class($e), []);
            return 'The welcome email was not sent: WHMCS reported an error (see the module log).';
        }

        if (is_array($result) && ($result['result'] ?? '') === 'success') {
            return null;
        }
        self::log('welcome mail not sent', is_array($result) ? $result : []);
        return self::failureText(is_array($result) ? (string) ($result['message'] ?? '') : '');
    }

    /**
     * What to tell the admin for a SendEmail error. The two documented template errors get
     * the fix; anything else is WHMCS's own message.
     *
     * @internal public for unit tests.
     */
    public static function failureText(string $whmcsMessage): string
    {
        $name = '"' . self::TEMPLATE_RESELLER . '"';
        if (stripos($whmcsMessage, 'template not found') !== false) {
            return "The welcome email was not sent: the email template {$name} does not exist. Create it (type Product,"
                . ' this exact name) with the text in INSTALL.md, Step 5.';
        }
        if (stripos($whmcsMessage, 'template is disabled') !== false) {
            return "The welcome email was not sent: the email template {$name} is disabled.";
        }
        $whmcsMessage = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $whmcsMessage));
        return 'The welcome email was not sent' . ($whmcsMessage !== '' ? ': ' . mb_substr($whmcsMessage, 0, 200) : '.');
    }

    /** @internal public for unit tests. */
    public static function mergeFields(string $servicePageUrl, array $context): array
    {
        $ns     = implode("\n", array_map('strval', (array) ($context['nameservers'] ?? [])));
        $portal = (string) ($context['portal_url'] ?? '');
        return [
            'dns_manage_url'         => $servicePageUrl,
            'dns_nameservers'        => $ns,
            'dns_portal_url'         => $portal,
            'dns_soa_email'          => (string) ($context['soa_email'] ?? ''),
            // Templates written for 1.9.9 and earlier.
            'paneldns_login_url'     => $servicePageUrl,
            'paneldns_login_expires' => 'no expiry',
            'paneldns_portal_url'    => $portal,
            'paneldns_org_slug'      => (string) ($context['org_slug'] ?? ''),
            'paneldns_nameservers'   => $ns,
            'portal_url'             => $portal,
            'org_slug'               => (string) ($context['org_slug'] ?? ''),
            'nameservers'            => $ns,
            'soa_email'              => (string) ($context['soa_email'] ?? ''),
        ];
    }

    /**
     * The client area's product details page for a service, from WHMCS's System URL
     * (https://developers.whmcs.com/api-reference/getconfigurationvalue/). '' if unknown.
     *
     * @internal public for unit tests.
     */
    public static function servicePageUrl(int $serviceId): string
    {
        $base = '';
        try {
            $r = localAPI('GetConfigurationValue', ['setting' => 'SystemURL']);
            if (is_array($r) && ($r['result'] ?? '') === 'success') $base = trim((string) ($r['value'] ?? ''));
        } catch (\Throwable $e) { /* below */ }

        if (preg_match('#^https?://[^\s"\'<>]+$#i', $base) !== 1) return '';
        return rtrim($base, '/') . '/clientarea.php?action=productdetails&id=' . $serviceId;
    }

    /**
     * SETUP-CHECK-01: is the template there? null when WHMCS did not answer.
     * https://developers.whmcs.com/api-reference/getemailtemplates/
     */
    public static function templateExists(): ?bool
    {
        try {
            $r = function_exists('localAPI') ? localAPI('GetEmailTemplates', ['type' => 'product']) : null;
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($r) || ($r['result'] ?? '') !== 'success') return null;

        $list = $r['emailtemplates']['emailtemplate'] ?? $r['emailtemplates'] ?? null;
        if (!is_array($list)) return null;
        foreach ($list as $t) {
            if (is_array($t) && (string) ($t['name'] ?? '') === self::TEMPLATE_RESELLER) return true;
        }
        return false;
    }

    private static function log(string $msg, array $ctx): void
    {
        if (function_exists('logModuleCall')) {
            logModuleCall('paneldns', 'PanelDnsResellerWelcomeMail', $msg, $ctx);
        }
    }
}
}
