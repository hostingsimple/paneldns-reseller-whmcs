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
 *   - "Open DNS control panel" → POST /api/v1/sub-clients/{id}/sso-token → 302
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
        // ADMIN-SSO-01 (v1.10.0): the button on a server in the server list; it opens the
        // reseller's own PanelDNS dashboard.
        'AdminSingleSignOnLabel'                   => 'Open PanelDNS',
        // The button on the service page, for the customer and for staff. CLIENT-TEXT-01
        // (v1.10.0): customers buy from the reseller, so it does not name PanelDNS.
        'ServiceSingleSignOnLabel'                 => PanelDnsResellerService::buttonText('open_portal'),
        'ListAccountsUniqueIdentifierDisplayName'  => 'PanelDNS Sub-client ID',
        // SYNC-ID-01 (v1.10.0): Server Sync compares 'domain', 'username' or
        // 'customfield.x' only (https://developers.whmcs.com/provisioning-modules/meta-data-params/).
        // Up to 1.9.9 this said 'dedicatedip', so no service matched its account. The id is
        // therefore also stored in Username. It is still READ from Dedicated IP only.
        'ListAccountsUniqueIdentifierField'        => 'username',
        // FIX-M18: ListAccountsProductField tells WHMCS which config option
        // holds the identifying product field for the Sync tool. configoption1
        // is Domain Limit — the primary plan discriminator for this module.
        'ListAccountsProductField'                 => 'configoption1',
    ];
}

function paneldnsreseller_ConfigOptions(): array
{
    return [
        'Domain Limit' => [
            'Type'        => 'text',
            'Size'        => 6,
            'Default'     => '5',
            'Description' => 'The most domains one customer can have. PanelDNS calls a domain a zone and a customer a sub-client. 0 = the limit of your own PanelDNS plan.',
        ],
        'Max Records Per Domain' => [
            'Type'        => 'text',
            'Size'        => 6,
            'Default'     => '100',
            'Description' => 'The most DNS records each domain can have. 0 = the limit of your own PanelDNS plan.',
        ],
        'Send Welcome Email' => [
            'Type'        => 'yesno',
            'Default'     => 'yes',
            'Description' => 'When the account is created, email the customer a link to this service and their nameservers. Needs the "PanelDNS Reseller Welcome" email template (INSTALL.md, Step 5). Leave the product\'s own Welcome Email empty, or the customer gets two.',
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
            'Description' => 'Optional. The first nameserver the customer sees in the welcome email, instead of your PanelDNS default.',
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
        'Add New Domains Automatically' => [
            'Type'        => 'yesno',
            'Default'     => 'yes',
            'Description' => 'When a domain on this client\'s account is registered, or its transfer completes, it is added to their DNS service automatically.',
        ],
        'Remove Expired Domains Automatically' => [
            'Type'        => 'yesno',
            'Default'     => 'no',
            'Description' => 'When a domain is deleted or expires, remove its DNS records from PanelDNS. Off by default. Turn it on only if you are sure customers do not need them.',
        ],
        // configoption11 — GRACE-01
        'Termination Grace Period (Days)' => [
            'Type'        => 'text',
            'Size'        => 4,
            'Default'     => '0',
            'Description' => 'Days to wait after a termination before the customer\'s DNS account and domains are deleted for good. 0 = delete at once (default). Until then the account is suspended in PanelDNS; the nightly run deletes it when the days are over.',
        ],
        // configoption12 — ZONE-OWN-02 (v1.9.5). WHMCS stores module options by position
        // (configoptionN), so inserting above it would shift the rest.
        'Allow Domains Not in This Account' => [
            'Type'        => 'yesno',
            'Default'     => 'no',
            'Description' => 'Off (default): a customer can add only a domain that is Active on their own WHMCS account. On: any name, except one that is, contains or sits inside another customer\'s domain. A domain the customer does not own is answered with their records once that domain points at your nameservers, so turn this on only if your customers bring domains registered elsewhere.',
        ],
        // configoption13 — USAGE-OPTIN-01 (v1.10.0).
        'Report Counts as Disk/Bandwidth Usage' => [
            'Type'        => 'yesno',
            'Default'     => 'no',
            'Description' => 'Off (default): nothing is written. On: the daily usage update stores the number of domains in the WHMCS disk usage field and the number of records in the WHMCS bandwidth usage field. WHMCS shows both as MB, and other addons may read them as real disk and bandwidth. Services are skipped while Overages Billing is on for this product.',
        ],
        // configoption14 — ZONE-SERVER-01 (v1.10.0).
        'DNS Server ID' => [
            'Type'        => 'text',
            'Size'        => 6,
            'Default'     => '',
            'Description' => 'Optional. The number of the PanelDNS DNS server that new domains of this product go on. Empty: the default DNS server of your PanelDNS organisation.',
        ],
        // configoption15 — DEFAULT-RECORDS-01 (v1.10.0). New options go BELOW this one:
        // WHMCS stores options by position (configoptionN), 24 at most.
        'Records for New Domains' => [
            'Type'        => 'textarea',
            'Rows'        => 4,
            'Cols'        => 50,
            'Default'     => '',
            'Description' => 'Optional. Added to every new domain, one record per line: name, type, value. For example "@ A 203.0.113.10" and "www CNAME @". MX and SRV need a priority first: "@ MX 10 mail.@". In CNAME, MX, NS and SRV values, @ is the domain. Types: A, AAAA, CNAME, MX, TXT, NS, SRV, CAA. At most 20 lines.',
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
        'Check Setup'          => 'checkSetup',
        'Resend Welcome Email' => 'resendWelcome',
        'Resync Status'        => 'resyncStatus',
        // BULK-BUTTON-01 (v1.10.0): up to 1.9.9 this was offered through a
        // `ServerCustomButtonArray` function, which WHMCS does not have
        // (https://developers.whmcs.com/provisioning-modules/supported-functions/), so
        // it was never shown. WHMCS documents no admin page or server-level button for a
        // server module; a button on a service page is what it does document
        // (https://developers.whmcs.com/provisioning-modules/custom-functions/).
        'Bulk Sync (all services on this server)' => 'bulkSync',
        // Logging in to the customer's DNS control panel is ServiceSingleSignOn().
    ];
}

/**
 * Bulk sync all Active/Suspended services on this server to PanelDNS
 * sub-clients. Creates a sub-client for each unprovisioned service; a service
 * whose client email already has a sub-client is listed for review and NEVER
 * linked (NO-EMAIL-LINK-01, v1.9.4 — WHMCS does not verify emails). Idempotent;
 * capped at 200 new services per run.
 *
 * BULK-BUTTON-01: run from the button on any service of the server, by an admin with the
 * "Perform Server Operations" permission.
 */
function paneldnsreseller_bulkSync(array $params): string
{
    return PanelDnsResellerService::bulkSyncButton($params);
}

/**
 * TESTCONN-01 (v1.10.0): the Test Connection button of the server page. The return shape is
 * the one of WHMCS's sample module
 * (https://github.com/WHMCS/sample-provisioning-module). PHP function names are
 * case-insensitive, so up to 1.9.9 WHMCS found the per-service button's testConnection()
 * here, which returned a string. That button is now "Check Setup" (checkSetup).
 *
 * @return array{success: bool, error: string}
 */
function paneldnsreseller_TestConnection(array $params): array
{
    return PanelDnsResellerService::testServerConnection($params);
}

/** The per-service "Check Setup" button: 'success', or what to fix. */
function paneldnsreseller_checkSetup(array $params): string
{
    return PanelDnsResellerService::checkSetup($params);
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
 * AdminSingleSignOn — the "Open PanelDNS" button on a server in the server list
 * (ADMIN-SSO-01). Opens the reseller's PanelDNS dashboard; staff sign in there.
 *
 * @return array{success: bool, redirectTo?: string, errorMsg?: string}
 */
function paneldnsreseller_AdminSingleSignOn(array $params): array
{
    return PanelDnsResellerService::adminSso($params);
}

/**
 * Re-send the welcome email. Useful when the original was lost, or the client was
 * bulk-synced without one. Answers with the reason when WHMCS did not send it.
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
 * ServiceSingleSignOn — WHMCS calls this for "Open DNS control panel", which the customer
 * has on their service page and staff have on the service in the admin area
 * (https://developers.whmcs.com/provisioning-modules/single-sign-on/). Mints a 60-second
 * login link to the customer's DNS control panel.
 *
 * @return array{success: bool, redirectTo?: string, errorMsg?: string}
 */
function paneldnsreseller_ServiceSingleSignOn(array $params): array
{
    return PanelDnsResellerService::clientSso($params);
}

/**
 * MANAGE-DNS-01 (v1.10.0): the DNS links among the service's quick actions (the Active
 * Products panel on the client home page and the service's Actions menu), WHMCS 8.5+.
 * WHMCS shows them only to users with the `productsso` permission, the one the DNS pages
 * need. https://developers.whmcs.com/provisioning-modules/custom-actions/
 *
 * PANEL-FIRST-01 (v1.11.0): the DNS control panel first, then "Quick edit". The first goes
 * through the module's own sign-in page (customAction=sso), not straight to PanelDNS: when
 * the sign-in fails, that page offers Quick edit. WHMCS does not say what it does with an
 * errorMsg here.
 *
 * @return \WHMCS\Module\Server\CustomActionCollection
 */
function paneldnsreseller_CustomActions(array $params)
{
    $actions   = new \WHMCS\Module\Server\CustomActionCollection();
    $serviceId = (int) ($params['serviceid'] ?? 0);
    if ($serviceId > 0) {
        foreach (['dnspanel' => ['open_portal', 'sso'], 'managedns' => ['quick_edit', 'zones']] as $id => [$text, $page]) {
            $actions->add(\WHMCS\Module\Server\CustomAction::factory(
                $id,
                PanelDnsResellerService::buttonText($text),
                static fn (): array => [
                    'success'    => true,
                    'redirectTo' => PanelDnsEmbeddedDnsManager::absolutePageUrl($serviceId, $page),
                ],
                [],
                [PanelDnsResellerService::MANAGE_PERMISSION],
                true
            ));
        }
    }
    return $actions;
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
 * MetricProvider — the number of domains and records of each service, for WHMCS Usage
 * Billing (METRICS-01). WHMCS 7.9 and later call it. Nothing is charged until the reseller
 * switches a metric on for a product and sets a price.
 * https://developers.whmcs.com/provisioning-modules/usage-metrics/
 */
function paneldnsreseller_MetricProvider($params)
{
    require_once __DIR__ . '/lib/PanelDnsResellerMetrics.php';
    return new PanelDnsResellerMetrics((array) $params);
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
