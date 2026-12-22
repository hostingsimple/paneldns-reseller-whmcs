<?php

/**
 * paneldnsreseller — WHMCS server module for selling sub-client DNS hosting.
 *
 * MODULE-NAME-01 (v1.9.3): the folder, this file and every function prefix are
 * `paneldnsreseller` — WHMCS module names must be a single word of lowercase letters
 * and numbers, and WHMCS calls "{folder}_{Function}". Up to 1.9.2 the folder was
 * `paneldns-reseller` while the functions were `paneldns_reseller_*`, so WHMCS could
 * call none of them. lib/PanelDnsResellerMigration.php moves existing products and
 * servers to the new name.
 *
 * Drives the reseller-tier Public API (/api/v1). Used by a reseller who has
 * a PanelDNS org and wants to sell DNS to their own customers via WHMCS:
 *   - WHMCS Create → POST /api/v1/sub-clients
 *   - WHMCS Suspend → PATCH /api/v1/sub-clients/{id} {status: suspended}
 *   - WHMCS Unsuspend → PATCH … {status: active}
 *   - WHMCS Terminate → DELETE /api/v1/sub-clients/{id}; PanelDNS 3.106.1+ deletes its
 *     zones (Panel Sync zones go back to the org) (TERM-ZONES-02, v1.9.7)
 *   - WHMCS ChangePackage → PATCH … {zone_limit, max_records}
 *   - "Login to PanelDNS Portal" → POST /api/v1/sub-clients/{id}/sso-token → 302
 *
 * Authentication: a per-user Sanctum Bearer token issued by the reseller's
 * own PanelDNS dashboard (Settings → API Tokens). Scopes: sub_clients:read,
 * sub_clients:write, zones:read, zones:write, records:read, records:write — see
 * INSTALL.md for which feature needs which.
 *
 * See INSTALL.md in the repo root for setup.
 *
 * @package paneldns-whmcs
 */

if (!defined('WHMCS')) {
    die('Access denied.');
}

require_once __DIR__ . '/lib/PanelDnsResellerModule.php';

/**
 * Module version. Surfaced in AdminServicesTabFields() so the operator can
 * see at a glance which module build is installed against each WHMCS service.
 * UA-VERSION-01 (v1.9.9): declared once, in PanelDnsResellerModule::VERSION, which
 * the API User-Agent also reads.
 */
if (!defined('PANELDNS_RESELLER_MODULE_VERSION')) {
    define('PANELDNS_RESELLER_MODULE_VERSION', PanelDnsResellerModule::VERSION);
}

require_once __DIR__ . '/lib/PanelDnsResellerService.php';
require_once __DIR__ . '/lib/PanelDnsApi.php';

function paneldnsreseller_MetaData(): array
{
    return [
        'DisplayName'                              => 'PanelDNS (Reseller — Sub-client DNS Hosting)',
        'APIVersion'                               => '1.1',
        'RequiresServer'                           => true,
        // Adds a "Login to PanelDNS as Client" link button in the admin
        // service detail page that redirects the admin's browser to the
        // sub-client's authenticated portal session via SSO.
        'AdminSingleSignOnLabel'                   => 'Login to PanelDNS as Client',
        // Adds "Login to PanelDNS" to the client's service page in the
        // WHMCS client area, outside the module's own template.
        'ServiceSingleSignOnLabel'                 => 'Login to PanelDNS',
        'ListAccountsUniqueIdentifierDisplayName'  => 'PanelDNS Sub-client ID',
        // Sub-client IDs are stored in tblhosting.dedicatedip — this tells
        // WHMCS which service field to compare against ListAccounts results.
        'ListAccountsUniqueIdentifierField'        => 'dedicatedip',
        // FIX-M18: ListAccountsProductField tells WHMCS which config option
        // holds the identifying product field for the Sync tool. configoption1
        // is Zone Limit — the primary plan discriminator for this module.
        'ListAccountsProductField'                 => 'configoption1',
    ];
}

function paneldnsreseller_ConfigOptions(): array
{
    return [
        'Zone Limit' => [
            'Type'        => 'text',
            'Size'        => 6,
            'Default'     => '5',
            'Description' => 'Maximum zones this sub-client can create. 0 = inherit org plan limit.',
        ],
        'Max Records Per Zone' => [
            'Type'        => 'text',
            'Size'        => 6,
            'Default'     => '100',
            'Description' => 'Maximum DNS records per zone. 0 = inherit org plan limit.',
        ],
        'Send Welcome Email' => [
            'Type'        => 'yesno',
            'Default'     => 'yes',
            'Description' => 'On CreateAccount, mint a 60-second portal SSO link and email it to the customer.',
        ],
        // T2.3 — per-product NS overrides for the welcome email.
        // The sub-client inherits the parent org's NS records server-side;
        // these fields only change which NS hostnames appear in the welcome
        // email and client-area "use these nameservers" panel — useful when
        // a single reseller org sells under multiple WHMCS brands.
        'NS1 Hostname' => [
            'Type'        => 'text',
            'Size'        => 32,
            'Default'     => '',
            'Description' => 'Optional. Overrides the org-default NS hostname shown to this sub-client in the welcome email.',
        ],
        'NS2 Hostname' => [
            'Type'        => 'text',
            'Size'        => 32,
            'Default'     => '',
            'Description' => 'Second NS hostname for the welcome email.',
        ],
        'NS3 Hostname' => [
            'Type'        => 'text',
            'Size'        => 32,
            'Default'     => '',
            'Description' => 'Third NS hostname (optional).',
        ],
        'NS4 Hostname' => [
            'Type'        => 'text',
            'Size'        => 32,
            'Default'     => '',
            'Description' => 'Fourth NS hostname (optional).',
        ],
        'SOA Email' => [
            'Type'        => 'text',
            'Size'        => 32,
            'Default'     => '',
            'Description' => 'SOA contact email shown in the welcome email. Defaults to the org\'s configured value.',
        ],
        'Auto-Create Zone on Domain Order' => [
            'Type'        => 'yesno',
            'Default'     => 'yes',
            'Description' => 'When a domain on this client\'s account is registered, or its transfer completes, automatically create a matching DNS zone in PanelDNS.',
        ],
        'Auto-Delete Zone on Domain Expiry' => [
            'Type'        => 'yesno',
            'Default'     => 'no',
            'Description' => 'When a domain is deleted or expires, remove the DNS zone. Disabled by default — enable only if you are sure clients do not need the zone data.',
        ],
        // configoption11 — GRACE-01
        'Termination Grace Period (Days)' => [
            'Type'        => 'text',
            'Size'        => 4,
            'Default'     => '0',
            'Description' => 'Days to wait before permanently deleting the sub-client after a WHMCS termination. 0 = delete immediately (default). During the grace period the sub-client is suspended in PanelDNS and removed nightly once the period expires.',
        ],
        // configoption12 — ZONE-OWN-02 (v1.9.5). WHMCS stores module options by position
        // (configoptionN), so inserting above it would shift the rest.
        'Allow Zones for Domains Not in This Account' => [
            'Type'        => 'yesno',
            'Default'     => 'no',
            'Description' => 'Off (default): a customer can add a zone only for a domain that is Active on their own WHMCS account. On: any name, except one that is, contains or sits inside another customer\'s zone. A zone for a domain the customer does not own takes over its DNS once that domain points at your nameservers, so turn this on only if your customers bring domains registered elsewhere.',
        ],
        // configoption13 — USAGE-OPTIN-01. Keep it last: WHMCS stores options by position.
        'Report Counts as Disk/Bandwidth Usage' => [
            'Type'        => 'yesno',
            'Default'     => 'no',
            'Description' => 'Off (default): nothing is written. On: the daily usage update stores the zone count in the WHMCS disk usage field and the record count in the WHMCS bandwidth usage field. WHMCS shows both as MB, and other addons may read them as real disk and bandwidth. Services are skipped while Overages Billing is on for this product.',
        ],
    ];
}

function paneldnsreseller_CreateAccount(array $params): string
{
    return PanelDnsResellerService::run('createAccount', $params);
}

function paneldnsreseller_SuspendAccount(array $params): string
{
    return PanelDnsResellerService::run('suspendAccount', $params);
}

function paneldnsreseller_UnsuspendAccount(array $params): string
{
    return PanelDnsResellerService::run('unsuspendAccount', $params);
}

function paneldnsreseller_TerminateAccount(array $params): string
{
    return PanelDnsResellerService::run('terminateAccount', $params);
}

function paneldnsreseller_ChangePackage(array $params): string
{
    return PanelDnsResellerService::run('changePackage', $params);
}

function paneldnsreseller_AdminCustomButtonArray(): array
{
    return [
        'Test Connection'      => 'testConnection',
        'Resend Welcome Email' => 'resendWelcome',
        'Resync Status'        => 'resyncStatus',
        // "Login to PanelDNS as Client" is now handled by AdminSingleSignOn()
        // which provides a proper browser redirect rather than a custom button.
    ];
}

/**
 * Server-level buttons shown on the WHMCS Server configuration page
 * (Admin → Setup → Servers → Edit). These operate across all services
 * on this server rather than on a single service row.
 */
function paneldnsreseller_ServerCustomButtonArray(): array
{
    return [
        'Bulk Sync Sub-clients' => 'bulkSync',
    ];
}

/**
 * Bulk sync all Active/Suspended services on this server to PanelDNS
 * sub-clients. Creates a sub-client for each unprovisioned service; a service
 * whose client email already has a sub-client is listed for review and NEVER
 * linked (NO-EMAIL-LINK-01, v1.9.4 — WHMCS does not verify emails). Idempotent;
 * capped at 200 services per run.
 */
function paneldnsreseller_bulkSync(array $params): string
{
    return PanelDnsResellerService::bulkSyncForServer($params);
}

function paneldnsreseller_testConnection(array $params): string
{
    return PanelDnsResellerService::run('testConnection', $params);
}

function paneldnsreseller_resyncStatus(array $params): string
{
    return PanelDnsResellerService::run('resyncStatus', $params);
}

function paneldnsreseller_AdminServicesTabFields(array $params): array
{
    return PanelDnsResellerService::adminServicesTabFields($params);
}

/**
 * AdminSingleSignOn — WHMCS calls this when the admin clicks
 * "Login to PanelDNS as Client" in the service detail page.
 * Mints a 60-second SSO token and redirects the admin's browser
 * to the sub-client's authenticated portal session.
 *
 * @return array{success: bool, redirectTo?: string, errorMsg?: string}
 */
function paneldnsreseller_AdminSingleSignOn(array $params): array
{
    return PanelDnsResellerService::adminSso($params);
}

/**
 * Re-send the welcome email with a fresh SSO link. Useful when the
 * original email was lost, expired, or the client was bulk-synced
 * without a welcome email being sent.
 */
function paneldnsreseller_resendWelcome(array $params): string
{
    return PanelDnsResellerService::run('resendWelcome', $params);
}

/**
 * ListAccounts — returns all sub-clients on this server so WHMCS can
 * cross-reference provisioned accounts against its service records and
 * surface any orphaned or mismatched services via the Sync tool.
 */
function paneldnsreseller_ListAccounts(array $params): array
{
    return PanelDnsResellerService::listAccounts($params);
}

/**
 * ServiceSingleSignOn — WHMCS calls this when the client clicks
 * "Login to PanelDNS" on their service page in the client area.
 * Works the same as AdminSingleSignOn but is triggered client-side.
 *
 * @return array{success: bool, redirectTo?: string, errorMsg?: string}
 */
function paneldnsreseller_ServiceSingleSignOn(array $params): array
{
    return PanelDnsResellerService::clientSso($params);
}

/**
 * UsageUpdate — WHMCS calls this once a day per server. Writes tblhosting for services
 * whose product opts in (configoption13): zones as "disk", records as "bandwidth"
 * (USAGE-SRV-01, USAGE-OPTIN-01).
 */
function paneldnsreseller_UsageUpdate(array $params): void
{
    PanelDnsResellerService::usageUpdate($params);
}

/**
 * ClientArea — the product details page. CLIENT-ROUTE-01 (v1.9.3): the embedded DNS
 * pages (zones, records, create, import, export and the do-* form targets) are chosen
 * by the `customAction` request parameter, the pattern WHMCS's sample provisioning
 * module uses. Up to 1.9.2 the links used `modop=custom&a=<page>`, which makes WHMCS
 * call a function named paneldns…_<page> that never existed (and could not, for the
 * hyphenated names), and the dispatcher read $params['customAction'], which WHMCS
 * never sets — so the embedded manager was unreachable.
 */
function paneldnsreseller_ClientArea(array $params): array
{
    return PanelDnsResellerService::clientArea($params);
}
