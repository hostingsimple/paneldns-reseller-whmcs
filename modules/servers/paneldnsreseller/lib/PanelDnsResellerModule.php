<?php

if (!defined('WHMCS')) { die('Access denied.'); }

/**
 * UA-VERSION-01 (v1.9.9): the module's release version, declared once.
 *
 * PANELDNS_RESELLER_MODULE_VERSION (paneldnsreseller.php) and the API User-Agent
 * (shared/PanelDnsApi.php, PanelDnsResellerApi::userAgent()) both read it. It lives here, in
 * lib/, rather than in paneldnsreseller.php because WHMCS loads hooks.php (drift sync, grace
 * cron, domain and addon hooks) without the main module file, and those calls must report the
 * same version. Up to 1.9.8 the User-Agent sent a separate constant that said 0.1.0.
 *
 * Bump this, build.php's default, CHANGELOG, README and CLAUDE.md together
 * (tests/UserAgentVersionTest.php checks build.php and CHANGELOG).
 */
if (!class_exists('PanelDnsResellerModule', false)) {
final class PanelDnsResellerModule
{
    public const VERSION = '1.10.1';
}
}
