# PanelDNS Reseller Module for WHMCS

[![Latest Release](https://img.shields.io/github/v/release/hostingsimple/paneldns-reseller-whmcs)](https://github.com/hostingsimple/paneldns-reseller-whmcs/releases/latest) [![Release](https://github.com/hostingsimple/paneldns-reseller-whmcs/actions/workflows/release.yml/badge.svg)](https://github.com/hostingsimple/paneldns-reseller-whmcs/actions/workflows/release.yml) [![License](https://img.shields.io/github/license/hostingsimple/paneldns-reseller-whmcs)](LICENSE) ![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white) ![WHMCS](https://img.shields.io/badge/WHMCS-8.7%2B-blue)

Sell DNS hosting to your WHMCS clients as a managed service. When a client orders
your DNS product, this module automatically provisions them as a sub-client inside
your [PanelDNS](https://paneldns.com) reseller account — no manual steps required.

---

## What it does

| Lifecycle | What happens |
|---|---|
| Client orders product | Sub-client created in PanelDNS, the ordered domain added, welcome email sent with a link to the service and the nameservers |
| Admin suspends service | Sub-client suspended in PanelDNS: the customer can no longer change DNS, but their domains keep working |
| Admin unsuspends | Sub-client re-activated |
| Client pays an overdue invoice | WHMCS unsuspends a service it suspended for non-payment (Automation Settings → Enable Unsuspension), which re-activates the sub-client. A suspension with any other reason stays |
| Admin terminates | The sub-client is deleted, and PanelDNS (3.106.1+) deletes its zones with it; Panel Sync zones go back to your org instead (or it is suspended for a configurable grace period, and deleted when it ends) |
| Admin changes package | Zone and record limits updated (zone limit = plan + active "+N Zones" or "+N Domains" addons) |
| Client updates profile | Name synced to PanelDNS automatically (the email stays fixed — it is the sub-client's sign-in identity) |

### Additional features

- **Embedded DNS manager** — clients manage their zones and records directly inside
  the WHMCS client area without leaving your billing portal. Available for Active
  services, to the account owner and to users with the **Perform Single Sign-On**
  permission (v1.9.6)
- **Your brand only** (v1.10.0) — the client area, its messages and downloaded files do not name
  PanelDNS, and the pages take the colours of your own WHMCS theme, light or dark, on phones too
  (new look in v1.11.0)
- **Add a domain with one click** (v1.10.0) — customers see their other active domains with an
  Add button
- **Your DNS control panel first** (v1.11.0) — **Open DNS control panel** is the main button on the service
  page, in its menu and on each domain's page, where it opens at that domain; **Quick edit** beside it
  opens the DNS pages inside WHMCS
- **Help with moving a domain** (v1.10.0) — copy the records it has now (20 at a time), set up
  Google Workspace or Microsoft 365 email with a preview, change its nameservers with one button when it is Active on
  the customer's account, and see whether it points here yet
- **A form for each record type** (v1.10.0) — separate fields for SRV, CAA, TLSA and SSHFP, ALIAS
  records, notes, and search in long lists; all of it works without JavaScript
- **Change history with undo** (v1.10.0) — for each domain, what changed in the last 90 days, when and
  by whom (the customer, your team or automatic), with an Undo button. Needs a PanelDNS that
  offers it; an older one does not show it
- **Web redirects** (v1.10.0) — send visitors of a name on to another address, where your PanelDNS plan
  includes redirects
- **Certificates and lookups** (v1.10.0) — the end date of the website's certificate and the DNS lookups
  of the last 24 hours, where your PanelDNS plan includes them
- **Seven languages** (v1.10.0) — the customer pages follow the language of the customer's WHMCS
  account: English, Spanish, French, German, Portuguese, Simplified and Traditional Chinese. All
  but English are **machine translated**; corrections are welcome. Any other language shows English
- **Usage billing** (v1.10.0) — WHMCS can count the domains and records of each service, so you can
  charge for them. Nothing is charged until you set a price
- **Domains and records for your support team** (v1.10.0) — on the service page in the admin area, to
  read only, with links to PanelDNS
- **Records for new domains** (v1.10.0) — a list per product, for example your web and mail
  server, that is added to every new domain
- **Setup check** (v1.10.0) — Test Connection and the Check Setup button say what is missing: token
  scopes, days left, default DNS server, email template
- **DNSSEC signing** — clients can enable/disable DNSSEC on each zone from the record
  manager; DS records are displayed for submission at the domain registrar (requires
  PanelDNS 3.24+, silently hidden for older installs or providers without DNSSEC support)
- **BIND zone export and import** — clients can download any zone as a BIND-format
  `.zone` file from the record manager, and import a zone file of up to 51,200 characters
  (PanelDNS's limit per import)
- **Nameserver card** — the client area always shows the nameservers clients need to
  set at their registrar, so they never need to dig through old welcome emails. The
  overview, welcome email and service notes show the org's effective nameservers (verified
  white-label names, else the server group's, else the platform defaults; PanelDNS
  3.152.0+, older servers show the configured names); the records page shows the zone's own
  nameservers, which differ when the zone's DNS provider assigns its own. In the service
  notes they sit between `[paneldns-nameservers]` and `[/paneldns-nameservers]`; the module
  replaces only that block and keeps the rest of the notes
- **Auto-create DNS zones** — when a domain on the client's account is registered
  through WHMCS, or its transfer completes, a matching DNS zone is created automatically
  in PanelDNS
- **Zones only for the client's own domains** — clients can add zones only for domains
  that are Active on their own WHMCS account, unless the product allows others; even
  then, never a name that overlaps another customer's zone (v1.9.5)
- **Addon products for extra zones** — sell addons whose name ends in `+N Zones` or `+N Domains`
  (e.g. "Acme DNS +10 Domains"). The zone limit is always the plan's limit plus the active
  zone packs, so activation raises it, suspension lowers it, and unsuspending or a package
  change keeps it right. Other addons never change the limit (v1.9.6)
- **Live usage panel** — the admin service detail page shows domains used vs limit, the total
  number of records and the actual zone names
- **Zone health widget** — clients see any non-active zones flagged at the top of
  their client area so they spot problems immediately
- **Bulk sub-client sync** — a button on any service of the server provisions all existing WHMCS
  clients in one run; idempotent (safe to re-run at any time). A client whose email
  already has a PanelDNS sub-client is listed for review and never linked automatically
- **Daily drift sync** — a background job compares WHMCS and PanelDNS statuses. WHMCS is
  the source of truth: a sub-client re-activated in PanelDNS while WHMCS has the service
  suspended is suspended again, a sub-client suspended or cancelled in PanelDNS is mirrored
  into WHMCS, and one PanelDNS cannot find is flagged for review, never terminated (v1.9.6)
- **Client profile sync** — name changes in WHMCS are pushed to PanelDNS automatically
  (PanelDNS does not accept email or language changes through its API)
- **Consent at provisioning (GDPR)** — when a sub-client is provisioned, the module
  fetches the current platform legal version via `GET /api/v1/legal-version` and stamps
  `terms_acknowledged` + `terms_version` on the new sub-client record, creating a
  `ConsentRecord` in PanelDNS immediately. Requires PanelDNS 3.48.0+. Soft-fails
  gracefully if the endpoint is unreachable.
- **WHMCS Sync / ListAccounts** — the WHMCS server Sync tool works out of the box and
  sees every sub-client (paged 50 at a time, up to 5,000); use it to surface orphaned
  or unprovisioned services
- **A second DNS service for the same client** (v1.10.0) — it gets an account of its own, with its own
  domains and limits, that opens only from WHMCS. Needs a PanelDNS that offers it; with an older
  one the order gets a clear "upgrade the existing service" message
- **No account by email alone** — PanelDNS allows one sub-client per email in an
  organisation. Every other duplicate-email
  case (including a re-order after termination) fails with a message naming the existing
  sub-client and its service. An existing sub-client is never linked on email — the admin
  links it by hand after checking (see INSTALL.md → Troubleshooting)
- **Readable errors and rate-limit handling** — PanelDNS validation messages, "API
  switched off" and IP-allowlist refusals are shown as PanelDNS words them; a 429 is
  reported with its retry time and no further calls are made until it passes
- **Termination grace period** — optionally suspend a sub-client for N days before
  hard-deleting, giving you time to recover accidental cancellations

---

## Requirements

| Requirement | Version |
|---|---|
| WHMCS | 8.7 or later |
| PHP | 8.2 or later |
| PanelDNS | 3.106.1 or later (Terminate relies on PanelDNS deleting the sub-client's zones; earlier servers leave them live). 3.152.0+ for the effective nameservers (older servers show the configured ones). Consent stamping needs 3.48.0+. Checked against the 3.152.0 API |
| PHP extensions | `curl`, `json` (standard on all modern hosts) |

You must have an active PanelDNS account with at least one reseller org.

---

## Quick start

1. **Download** the latest `paneldns-reseller-whmcs-X.X.X.zip` from
   [Releases](https://github.com/hostingsimple/paneldns-reseller-whmcs/releases)
2. **Extract** the ZIP into your WHMCS root — it adds `modules/servers/paneldnsreseller/`
3. **Generate an API token** in your PanelDNS dashboard → Account → Integrations → API tokens, with the
   scopes `sub_clients:read`, `sub_clients:write`, `zones:read`, `zones:write`,
   `records:read`, `records:write`, or **Access → Billing module** where offered. Tokens expire:
   after 90 days, billing tokens after up to 365 (INSTALL.md, Step 1)
4. **Add a server** in WHMCS Admin → Setup → Servers, module *PanelDNS (Reseller — Sub-client
   DNS Hosting)*, and paste the token as the Access Hash

> **Upgrading from 1.9.2 or earlier:** the module folder is now `paneldnsreseller` (it was
> `paneldns-reseller`, a name WHMCS cannot call). Delete the old folder and follow
> [INSTALL.md → Upgrading](INSTALL.md#from-192-or-earlier--the-module-was-renamed) — one SQL
> statement per table, or let the module migrate itself, then save the product once.

Full step-by-step instructions: **[INSTALL.md](INSTALL.md)**

---

## Module config options

When creating a WHMCS product with this module, the following per-product settings
are available:

| Option | Default | Description |
|---|---|---|
| Domain Limit | 5 | The most domains one customer can have. 0 = the limit of your own PanelDNS plan. Can be overridden per-order using a WHMCS Configurable Option named `Domain Limit` (or `Zone Limit`, its name before 1.10.1). |
| Max Records Per Domain | 100 | The most DNS records each domain can have. 0 = the limit of your own PanelDNS plan. Can be overridden per-order using a WHMCS Configurable Option named `Max Records Per Domain` (or `Max Records Per Zone`, its name before 1.10.1). |
| Send Welcome Email | Yes | Email the client a link to their service page and their nameservers on provisioning. Needs the email template of INSTALL.md, Step 5. |
| NS1–NS4 Hostname | **(blank)** | Override the nameservers shown in the welcome email, service notes and overview for this product (white-label branding). Leave blank to use the org's effective nameservers. The records page shows each zone's own nameservers when PanelDNS has them. |
| SOA Email | **(blank)** | Override the SOA contact email shown in the welcome email. |
| Add New Domains Automatically | Yes | Automatically create a DNS zone when a domain on the client's account is registered, or its transfer completes (`DomainTransferCompleted`). A transfer that has only been submitted creates nothing. If the client has several DNS services with this on, the one ordered with the domain gets the zone; if none was, nothing is created and the Activity Log says why. |
| Remove Expired Domains Automatically | No | Remove the DNS zone when a domain is deleted. Disabled by default. Picks the service the same way as auto-create. |
| Termination Grace Period (Days) | 0 | Days to wait before permanently deleting the sub-client after termination. 0 = delete immediately. Sub-client is suspended during the grace period and hard-deleted nightly once it expires. Its zones are deleted with it; during the grace period they keep resolving. |
| Allow Domains Not in This Account | **No** | `configoption12`, added in 1.9.5. **Off:** a client can add a zone only for a domain that is Active on their own WHMCS account. **On:** any name, except one that equals, contains or sits inside another customer's zone (or one of your org's own zones). Turn it on only if your customers host domains registered elsewhere. A zone for a domain the client does not own takes over that domain's DNS once it points at your nameservers. |
| Report Counts as Disk/Bandwidth Usage | **No** | `configoption13`. Leave off unless you want zone and record counts in WHMCS's disk and bandwidth usage fields, which WHMCS labels MB. Skipped while Overages Billing is on for the product. |
| DNS Server ID | **(blank)** | `configoption14`, added in 1.10.0. The number of the PanelDNS DNS server for new domains of this product. Blank uses the organisation's default DNS server. |
| Records for New Domains | **(blank)** | `configoption15`, added in 1.10.0. Records added to every new domain, one per line: name, type, value. See INSTALL.md, Step 4. |

### Per-order zone limits with WHMCS Configurable Options

To let customers choose their zone limit at checkout, create a WHMCS Configurable
Option on the product named exactly `Domain Limit` (`Zone Limit`, the name before 1.10.1, still works) with the desired values (e.g.
5 / 10 / 25). The module checks for this option first and falls back to the
product-level Domain Limit only if it is not set, or is not a positive number. To offer
"no limit", use the value `unlimited` (v1.10.0); a chosen `0` never removes the limit.

---

## Admin buttons

**Per-service** (visible on each individual service in WHMCS Admin):

| Button / link | What it does |
|---|---|
| **Open DNS control panel** **(link)** | Mints a 60-second SSO token and opens the customer's PanelDNS portal, signed in as the customer |
| Check Setup | Tests the connection for this service and says what needs attention: token scopes and expiry, default DNS server, email template |
| Resend Welcome Email | Sends the welcome email again, and says why when it cannot |
| Resync Status | Compares this service with PanelDNS now, by the rules of the daily check, and refreshes the admin tab (v1.10.0; before, it only refreshed the tab) |
| Bulk Sync (all services on this server) | Creates PanelDNS sub-clients for all unprovisioned Active/Suspended services on this server in one run; services whose client email already has a sub-client are listed for review, never linked. Needs the admin permission **Perform Server Operations** |

**Server-level** (visible on the WHMCS Server configuration page):

| Button | What it does |
|---|---|
| **Open PanelDNS** **(link)** | Opens your own PanelDNS dashboard; you sign in there as usual (v1.10.0) |
| Test Connection | The same check as Check Setup, for the server |
| List Accounts / Sync | Built-in WHMCS tool — compares all sub-clients returned by the module against WHMCS services to surface orphaned or unprovisioned accounts |

---

## Directory structure

```
modules/servers/paneldnsreseller/      ← what the release ZIP installs
├── paneldnsreseller.php               WHMCS module functions (paneldnsreseller_*)
├── hooks.php                          cron, domain, addon and client-edit hooks
├── templates/client/                  client-area pages (?customAction=zones, records, …)
├── lang/                              customer texts, one file per language
└── lib/
    ├── PanelDnsResellerService.php    lifecycle, SSO, admin tab, client area
    ├── PanelDnsResellerHooks.php      hook logic (domain/addon/grace/client edit)
    ├── PanelDnsResellerMigration.php  pre-1.9.3 module-name migration
    ├── PanelDnsResellerModule.php     the module version
    ├── PanelDnsResellerLang.php       the customer's language
    ├── PanelDnsResellerText.php       wording of records and of API messages
    ├── EmbeddedDnsManager.php         in-WHMCS zone + record manager
    ├── PanelDnsResellerSetupPages.php copy records, email setup, nameservers
    ├── PanelDnsResellerZonePages.php  history and undo, redirects, certificates
    ├── PanelDnsResellerStaffCard.php  the card on the service page (styles: staff.css)
    ├── PanelDnsResellerStaffView.php  domains and records for staff
    ├── PanelDnsResellerMetrics.php    counts for WHMCS Usage Billing
    ├── PanelDnsResellerRecord.php     a record from a form: fields, checks
    ├── PanelDnsResellerLookup.php     DNS lookups of the customer's own domain
    ├── PanelDnsResellerEmailSetup.php Google Workspace and Microsoft 365 records
    └── PanelDnsApi.php, LicenceCheck.php, DriftSync.php, WelcomeMail.php
                                       ← copied from shared/ by build.php (not committed)
shared/                                source of the four copied files
tests/                                 PHPUnit suite (incl. a build-and-load test of the ZIP)
build.php                              builds dist/paneldns-reseller-whmcs-X.Y.Z.zip
```

---

## Security

- The API token is stored in WHMCS's encrypted server Access Hash. Module-log entries are
  scrubbed at any depth: passwords, tokens, secrets and keys are replaced by `[REDACTED]`,
  one-time SSO links are redacted whole (since 1.9.6), the secret values are also passed to WHMCS's
  log masking, `?search=` / `?email=` values are redacted from logged URLs, and zone files
  are logged by size only.
- Every client-area zone or record action first checks that the zone belongs to the
  service's own sub-client; record writes are additionally scoped to that zone by PanelDNS.
- Client-area forms carry a per-service CSRF token, rotated after each change; mutations
  are POST-only and the embedded manager is rate-limited to 60 requests per minute.
- Server hostnames that resolve to private or reserved addresses are refused (SSRF), and
  cURL is IPv4-only with TLS verification on. Since 1.9.6 the hostname is looked up once,
  checked before anything is sent, and cURL connects to exactly that address
  (`CURLOPT_RESOLVE`), so a second DNS answer cannot re-point the request.
- Network-level error text (hostnames, IPs, TLS detail) stays in the module log; WHMCS
  screens and the client area show a generic line. Since 1.9.6 the same goes for any
  error PanelDNS answers with HTTP 5xx (for example a DNS server's own error on a zone
  export or import); clients see PanelDNS's 4xx messages (validation, limits) only.
- **Client-area access (v1.9.6).** The portal button and the embedded DNS manager work
  only for an Active service, and only for the account owner or a user with the WHMCS
  **Perform Single Sign-On** permission on that account. Other users see the overview
  without the DNS buttons.
- **Terminate leaves the zones to PanelDNS (v1.9.7).** Since PanelDNS 3.106.1, deleting a
  sub-client deletes its zones server-side, and keeps Panel Sync zones (they go back to your
  org). 1.9.6 deleted every zone itself first, Panel Sync zones included; 1.9.7 makes only
  the sub-client delete. If a zone cannot be deleted, PanelDNS keeps the sub-client and
  Terminate fails, so it can be repeated. On PanelDNS before 3.106.1 the zones are left in
  place as org-level zones; the Activity Log says so.
- **Zone delete warnings (v1.9.7).** When PanelDNS deletes a zone but its DNS server refused,
  the client sees PanelDNS's warning instead of "Zone deleted.".
- **Nameserver changes (v1.10.0).** Only for a domain that is Active on the client's own WHMCS account
  and live on a DNS server, only to the nameservers PanelDNS gives for it, and only by the account
  owner or a user who may manage domains. Copied records come from the module's own lookup, never
  from the form.
- **Undo and redirects (v1.10.0).** The domain is checked against the service's own sub-client first,
  as for records. A redirect is read and compared with the domain before it is changed or
  deleted, and every write names the domain, so PanelDNS checks it too.
- **A second service (v1.10.0)** is recognised by the WHMCS client ID: the client's own live service on
  the same server, and the sub-client ID that staff or the module stored there. The email, custom
  fields and anything else a client can type play no part.
- **Forms (v1.10.0).** After a change the browser is redirected, so a refresh does not send it
  again. Deleting a domain asks for its name, and importing records asks for a confirmation.
- **The WHMCS service password is never sent (v1.10.0).** PanelDNS accounts are created without a
  password; customers sign in through WHMCS or set one at the portal.
- **The User-Agent names the real version (v1.9.9).** API calls send
  `paneldns-whmcs/<module version>`; earlier versions sent `paneldns-whmcs/0.1.0`.
- **Service notes are kept (v1.9.8).** The module writes the nameservers into its own
  `[paneldns-nameservers]` block and leaves the rest of the notes alone; earlier versions
  replaced the whole notes field on Create.
- **WHMCS is the source of truth for status (v1.9.6).** The drift sync never makes a
  service less restricted than WHMCS has it and never terminates a service because
  PanelDNS answered "not found".
- **Only named zone packs add zones (v1.9.6).** An addon's name must end in `+N Zones` or
  `+N Domains` (up to 1.9.9 only `PanelDNS +N Zones`);
  the limit is recomputed from the plan and the active packs, not adjusted.
- **Strict sub-client ids (v1.9.6).** Every nightly job and hook reads the sub-client id
  from Dedicated IP as a plain whole number only; an IP address there is never read as an
  id (`203.0.113.5` is not sub-client 203).
- **SSO links stay out of the module log (v1.9.6).** An SSO answer's `login_url` is
  redacted whole, and every token cut from a log entry is also masked by WHMCS.
- **No account linking by email (v1.9.4).** WHMCS does not verify client email addresses,
  so a service is linked only to the sub-client id PanelDNS issued for it, kept in the
  service's admin-only Dedicated IP field. SSO, suspend, terminate and the embedded DNS
  manager act on that id alone. A duplicate-email order fails with a message instead of
  adopting the existing sub-client, Bulk Sync reports email matches for review instead of
  linking them, and no client-fillable field (such as a product custom field) is read as
  the sub-client id. Linking an existing sub-client is always a per-service admin step.
- The nightly grace-period delete skips a sub-client that a live service now uses.
- **Zones only for the client's own domains (v1.9.5).** All your customers share your
  nameservers, which answer from the most specific zone they hold. So a zone for someone
  else's name, such as `shop.victim.com` or `victim.com` before its owner adds it, takes
  over that name's DNS. **Add Zone** accepts only a domain that is Active on the client's
  own WHMCS account. The service's Domain field does not count, because the client types
  it on the order form. With **Allow Domains Not in This Account** on, other
  names are allowed, except one that equals, contains or sits inside a zone that is not
  this client's. The check follows every page of the zone list and refuses the name if a
  lookup fails. Auto-create runs only for a domain on the client's account, on
  registration or a *completed* transfer. It never runs when a transfer is only submitted.
  When PanelDNS refuses a name as taken, the client sees only that the name is not
  available and the detail goes to the Activity Log, so customers cannot find out which
  names other customers host.
- **A payment never lifts a suspension through the module (v1.9.5).** The module has no
  invoice hook. Up to 1.9.4 it registered one (`InvoicePaymentSuccess`, a name WHMCS does
  not have) that re-activated every suspended service of a client on any payment, abuse
  suspensions included. Unsuspension on payment is left to WHMCS's own Enable Unsuspension,
  which calls the module's Unsuspend only for services WHMCS suspended for non-payment.

---

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for release history.

---

## Part of the PanelDNS ecosystem

| Repo | Who installs it |
|---|---|
| **paneldns-reseller-whmcs** (this repo) | Resellers — sells DNS hosting to WHMCS clients |
| paneldns-whmcs *(private)* | Platform operators — sells PanelDNS reseller accounts (module `paneldnsplatform`) |
| paneldns *(private)* | The SaaS platform itself: [paneldns.com](https://paneldns.com), [documentation](https://devdocs.paneldns.com) |

---

## License

MIT
