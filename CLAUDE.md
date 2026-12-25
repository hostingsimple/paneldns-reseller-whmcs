# PanelDNS Reseller WHMCS Module — Development Specification

> **Ecosystem context:** for how this repo fits with the SaaS platform and the platform
> WHMCS module — and the shared-file sync rules — see `ECOSYSTEM.md` in the main
> `paneldns` repo (https://github.com/hostingsimple/paneldns/blob/master/ECOSYSTEM.md).

## AI Assistant Rules

- **Check / scan / audit / question → report only.** When asked to check, scan, audit, review,
  or answer a question, produce a findings report and stop. Do NOT write code, edit files,
  commit, or push. Wait for explicit instruction before making any change.
- **Explicit instruction required before any write.**
- **README.md must be updated with every release.**

## Version history (summary)

| Version | Date | Notes |
|---|---|---|
| `1.0.0` | 2026-05-30 | Initial public release (split from paneldns-whmcs) |
| `1.1.0` | 2026-05-30 | Domain lifecycle automation, addon products, usage/health widgets |
| `1.2.0` | 2026-05-30 | Bulk sub-client sync, `searchSubClients()` API helper |
| `1.2.1` | 2026-05-30 | Security hardening — first OWASP audit |
| `1.3.0` | 2026-05-30 | AdminSingleSignOn, NS card, resend welcome, ListAccounts, ClientEdit hook, grace period |
| `1.3.1` | 2026-05-30 | SSO redirect fix, ServiceSingleSignOn, UsageUpdate, test suite expansion |
| `1.4.0` | 2026-05-30 | build.php ZIP fix, SMOKE-TEST.md, dependabot, CI improvements |
| `1.4.1` | 2026-06-03 | Security hardening — full OWASP re-audit (post-1.2.1 surface) |
| `1.5.0` | 2026-06-03 | Auto-unsuspend on payment, NS in service notes, zone quota pre-flight |
| `1.6.0` | 2026-06-03 | BIND zone export, client locale sync, `raw_body` in API responses |
| `1.7.0` | 2026-06-03 | DNSSEC card in the embedded DNS manager |
| `1.7.1` | 2026-06-03 | `shared/PanelDnsApi.php` synced from paneldns-whmcs |
| `1.7.2` | 2026-06-06 | OWASP hardening pass — SSRF pre-flight, error leakage, log sanitisation |
| `1.8.0` | 2026-06-07 | Consent stamping at provisioning (untagged) |
| `1.9.0` | 2026-06-07 | Consent fields on sub-client create (untagged) |
| `1.9.1` | 2026-06-16 | `PanelDnsReseller*` class prefix — coexists with the platform module (untagged) |
| `1.9.2` | 2026-08-27 | Past-due grace clock fix; `curl_close()` removed |
| `1.9.3` | 2026-11-08 | Rename to `paneldnsreseller` + migration; self-contained ZIP; `getLegalVersion` shipped; import `zone_file`; paging; duplicate email; grace cron; errors/429 |
| `1.9.4` | 2026-11-18 | Security: no account linking by email — Bulk Sync reports matches, duplicate-email Create never links, sub-client id from Dedicated IP only; grace cron skips a re-linked sub-client |
| `1.9.5` | 2026-11-18 | Security: zones only for the client's own domains (configoption12 opt-out with overlap check); auto-create on `DomainTransferCompleted`, not `AfterRegistrarTransfer`; generic "unavailable" for name conflicts; PAY-02: removed the `InvoicePaymentSuccess` hook that unsuspended on any payment |
| `1.9.6` | 2026-11-18 | Security (rescan Medium/Low) + paneldns-whmcs 1.1.4 shared-code port (strict ids, drift policy, log redaction): drift sync treats WHMCS as source of truth, never terminates on 404; only `PanelDNS +N Zones` addons, limit recomputed; client-area DNS needs an Active service and the `productsso` permission; Terminate deletes the zones first; delete-confirm attribute escaping; generic 0/5xx client errors; SSRF resolve-once-and-pin; deterministic service for domain hooks |
| `1.9.7` | 2026-11-30 | API parity with PanelDNS 3.152.0: Terminate is one `DELETE /sub-clients/{id}` (the server deletes the zones and keeps Panel Sync zones, TERM-ZONES-02); `effective` org nameservers, the zone's own on the records page (NS-EFFECTIVE-01, NS-ZONE-01); zone-delete `warning` shown (DELETE-WARN-01) |
| `1.9.8` | 2026-11-30 | Import cap counted in characters, invalid UTF-8 refused (IMPORT-CHARS-01); service notes: only the `[paneldns-nameservers]` block is replaced (NS-NOTES-02) |
| `1.9.9` | 2026-12-15 | User-Agent sends the module version, `paneldns-whmcs/<VERSION>`, not 0.1.0; version declared once in `lib/PanelDnsResellerModule.php` (UA-VERSION-01) |
| `1.10.0` | 2026-12-24 | Customer pages rebuilt on the theme's own classes, no PanelDNS name in the client area; default DNS server / `configoption14`, records for new domains `configoption15`, usage update opt-in `configoption13`; setup check with `GET /token`; welcome email links to the service page; Bulk Sync as a service button; drift cursor and marker; Server Sync by Username; no service password sent; copy records, email setup, nameserver change, form per record type, notes, search; server button opens the reseller's own PanelDNS; change history with undo, web redirects, certificate dates, second service per client, language files, usage metrics, staff view |
| `1.10.1` | 2026-12-25 | Screen details: redirect columns, dates on one line, Microsoft field only for Microsoft 365 (dns.js, `data-dnsm-mail`), nameserver list; product settings and staff tab say "domains" (labels only; order options accept old and new names, OPTION-NAMES-01) |
| `1.11.0` | 2026-12-25 | New look of the customer pages (`dns.css`, `dns.js`, all templates; the band and tabs of one domain, ZONE-HEAD-01) and the staff service tab as one card (STAFF-CARD-01, `PanelDnsResellerStaffCard`, `lib/staff.css`). No change in what the pages do. PANEL-FIRST-01: the DNS control panel is the customer's main button, the pages in WHMCS are "Quick edit" |
| `1.11.1` | 2026-12-25 | Copy records: a `*` CNAME, TXT or several addresses is copied once (SCAN-STAR-01), at most 20 records per press (SCAN-LIMIT-01); `mergeSpf()` replaces an include that has `?`, `~` or `-` (SPF-QUALIFIER-01) |

## Overview

A WHMCS provisioning module (server module) that connects a reseller's WHMCS installation
to their PanelDNS account. When a WHMCS client orders the DNS product, this module
provisions them as a sub-client in the reseller's PanelDNS org via the PanelDNS REST API
(`/api/v1`).

**Target audience:** PanelDNS resellers who use WHMCS to manage and bill their clients.

## Relationship to paneldns-whmcs (private repo)

This repo was extracted from `hostingsimple/paneldns-whmcs` (private) and made public so resellers
can audit and trust the code.

### Module name

The WHMCS module name is **`paneldnsreseller`** — folder, main file, function prefix
(`paneldnsreseller_*`) and `tblproducts.servertype` / `tblservers.type`. WHMCS calls
`<folder>_<Function>` and requires a single word of lowercase letters and numbers. Never
reintroduce a hyphen or underscore. `PanelDnsResellerMigration` moves pre-1.9.3 installs
(`paneldns-reseller`, `paneldns_reseller`); the operator module is `paneldnsplatform`.

Client-area pages are selected by `?customAction=` (not `modop=custom&a=`, which needs a
real module function per page).

WHMCS contract details that were wrong before 1.9.3 — keep them right:
- `AdminSingleSignOn` is the button of a **server** and gets server fields only, never a service
  (ADMIN-SSO-01): it opens the reseller's own PanelDNS. `ServiceSingleSignOn` signs in to the
  customer's portal, for the customer and for staff.
- `ServiceSingleSignOn` / `AdminSingleSignOn` return `['success' => true, 'redirectTo' => $url]`
  (not `redirectUrl`), or `['success' => false, 'errorMsg' => …]`.
- `localAPI('SendEmail', …)` takes `customvars` as a plain **array** (WHMCS also accepts
  `base64(serialize())`; never `base64(json_encode())`).
- A ticked yes/no module option is stored as `'on'` — test with `PanelDnsResellerHooks::isYes()`.
- `logModuleCall()`'s 6th argument masks literal **values**; pass secret values, never key
  names. `PanelDnsResellerApi::scrub()` redacts secret keys at any depth.
- Servertype filters use `PanelDnsResellerHooks::SERVERTYPES` (the name + legacy spellings);
  the drift sync covers this module only — the platform module reconciles its own.

### Account linking — never by email (v1.9.4, NO-EMAIL-LINK-01/02/03)

WHMCS does not verify client emails, so anything a client typed is attacker-controlled.
A service's sub-client is the id PanelDNS issued for it, stored in `tblhosting.dedicatedip`
(admin-only) — `subClientId()` reads nothing else. Never link, adopt or re-activate an
existing sub-client because its email (or any client-fillable field, e.g. a product
custom field) matches. A duplicate-email 422 fails CreateAccount with a message; Bulk Sync
lists email matches under "Needs review" and links nothing. Linking an existing sub-client
is a per-service admin step: enter the id in Dedicated IP and run Create. Email lookups
(`findSubClientByEmail()`) may only feed messages and review lists.

SECOND-SERVICE-01 (v1.10.0): a second service of the same WHMCS client gets an account of its own
through `same_client_as_sub_client_id`. The first id comes only from this client's own live service
rows on the same WHMCS server (`firstSubClientOfClient()`), never from the email or a field a client
can edit. Send no email and no password. Create looks for the service's number in the name first,
so that a retry does not make a duplicate, and takes only an account of the same customer that no
WHMCS service uses. Nobody can sign in to such an account at the portal: no portal address in its email.

### Zone ownership (v1.9.5, ZONE-OWN-01..05)

A reseller's customers share its nameservers, which answer from the most specific zone, so
a zone for someone else's name is a takeover of that name. Every path that creates a zone
must prove the name is the client's:

- Client area (`EmbeddedDnsManager::zoneCreateRefusal()`): a `tbldomains` row of the
  client (`$params['userid']`), exact lower-cased name, status `Active`. `Pending Transfer`
  is not ownership. `tblhosting.domain` (`$params['domain']`) is client-typed at order time
  and is never proof.
- `configoption12` "Allow Domains Not in This Account" (yesno, default off) lifts
  that, but `overlapRefusal()` still refuses a name equal to, above or inside any zone whose
  `sub_client_id` is not this service's (org-level zones included). It pages every listing
  and fails closed on an error or a truncated listing. New options go last: WHMCS stores
  them by position.
- Hooks: `AfterRegistrarRegistration` (successful register) and `DomainTransferCompleted`
  (sync cron). Never `AfterRegistrarTransfer`: it runs on submission, "regardless of success
  state". `onDomainEvent('create')` re-checks `tbldomains` itself.
- A 409 or a name-conflict 422 (`isNameConflict()`) shows only "This zone name is
  unavailable."; the detail goes to `logActivity()`. Never show PanelDNS's conflict wording
  to a client.

### Suspension and payment (v1.9.5, PAY-02)

No hook may unsuspend a service or write `tblhosting.domainstatus` on payment. WHMCS's
Enable Unsuspension already calls `UnsuspendAccount`, at payment time, only for services
it suspended for non-payment ("Overdue on Payment"), and `InvoicePaid` runs after it.
`InvoicePaymentSuccess` is not a WHMCS hook; the invoice hooks (`InvoicePaid`,
`InvoicePaidPreEmail`, `AddInvoicePayment`) pass `invoiceid`, not `userid`.
`tests/InvoicePaymentTest.php` fails if any of them is registered.

### WHMCS is the source of truth for status (v1.9.6, DRIFT-SOT-01, DRIFT-404-01)

Same policy as paneldns-whmcs 1.1.4 (DRIFT-TRUTH-01).
`PanelDnsResellerDriftSync::decide()` maps the upstream status and writes it only when
stricter (`STATUS_RANK` Active < Suspended < Terminated). It re-suspends in PanelDNS a
sub-client that is active while WHMCS has the service Suspended. Every other mismatch,
Pending and Completed included, is logged "drift reported, not applied". It never writes
Active, and a 429 stops the run. The one deliberate difference from paneldns-whmcs: a 404 never terminates here. It adds
`[paneldns-drift:not-found]` to the admin notes, and only when 404s are the exception on
that server; a mostly-404 server (3+) or a 401/403 is a token/org mistake and is left
alone for the run. Do not add any path that copies an upstream status into WHMCS that is
less restrictive than WHMCS's.

### Client-area access (v1.9.6, WHMCS-PERM-01, SVC-STATUS-01)

`clientArea()` gates `sso` and every `EMBEDDED_ACTIONS` page and form on two checks; a
refusal renders the overview with `paneldns_notice`:

- `$params['status'] === 'Active'` (a missing status refuses).
- `userMayManage()`: `\WHMCS\Authentication\CurrentUser` `user()` + `client()` (the client
  must be `$params['userid']`), then `Client::isOwnedBy($user)`, else
  `localAPI('GetUserPermissions', ['user_id', 'client_id'])` must list `productsso`
  ("Perform Single Sign-On", the permission WHMCS checks for ServiceSingleSignOn). Fails
  closed. `tests/Support/FakeWhmcsAuth.php` stands in for CurrentUser. A new client-area
  action must be in `EMBEDDED_ACTIONS` (or be `sso`) so the gate covers it.

### Addon zone packs (v1.9.6, ADDON-ZONES-01)

Only a predefined addon whose whole name matches `ZONE_PACK_PATTERN` (anything, then `+N Zones`
or `+N Domains`; only `PanelDNS +N Zones` before v1.10.0) grants zones; never add a fallback number. The zone limit is recomputed, never adjusted:
`limits()` = product/Configurable Option limit + `addonZones()` (active zone packs from
`tblhostingaddons`), 0 stays 0. The five addon state hooks re-apply it through
`localAPI('ModuleChangePackage')`, with `$addonStateOverride` carrying the state the addon
is moving to.

### Terminate leaves the zones to PanelDNS (v1.9.7, TERM-ZONES-02)

Since PanelDNS 3.106.1, `DELETE /sub-clients/{id}` deletes the sub-client's zones itself
(SEC-SUBCLIENT-DELETE-ZONES-01) and keeps Panel Sync zones, which go back to the org
(PSYNC-OWNERS-01). A zone it cannot delete keeps the sub-client and answers 502. It answers
`data.zones_deleted` and, when a DNS server refused, a top-level `warning`.
TerminateAccount and the grace cron make only that call; `logSubClientDeleted()` logs the
count and any warning, and says so when an older server reports no count. Never list and
delete zones before it: 1.9.6's `deleteSubClientZones()` (TERM-ZONES-01) did, and so
deleted the Panel Sync zones the server keeps.

### Nameservers (v1.9.7, NS-EFFECTIVE-01, NS-ZONE-01, DELETE-WARN-01)

- `GET /org/nameservers`: `nameservers` is the configured white-label set, verified or not;
  `effective` (3.152.0+) is what new zones get. `PanelDnsResellerService::orgNameservers()`
  reads `effective`, else `nameservers` only when `effective` is absent. Product overrides
  (configoption4-7) still win in `nameserversFor()` (overview, welcome email, service notes).
- The records page uses the zone's own `nameservers` (ZoneApiResource) through
  `zoneNameservers()`, else `nameserversFor()`.
- A 200 zone delete may carry `warning`; `PanelDnsResellerHooks::responseWarning()` reads it
  from `raw_body` (the shared client keeps only `data`/`meta`) and the client sees it.
- NS-NOTES-02 (v1.9.8): the service notes carry the list between `[paneldns-nameservers]` and
  `[/paneldns-nameservers]`; `PanelDnsResellerService::withNameserverNotes()` replaces only
  that block (and the unmarked pre-1.9.8 one). Never write `tblhosting.notes` whole: read it,
  change the module's own block or marker, keep the rest (as `withGraceMarker()` does).

### Errors, templates, SSRF, domain hooks (v1.9.6)

- ERR-LEAK-01: client-visible PanelDNS errors go through
  `PanelDnsEmbeddedDnsManager::clientError()`: status 0 or ≥ 500 → `MSG_SERVER_ERROR`,
  detail to `logModuleCall()`; 4xx text is shown.
- TPL-ATTR-01: never output a Smarty variable inside an `on…="…"` attribute or
  `json_encode` outside `<script>`; pass values in `data-…="{$v|escape}"`.
  `tests/TemplateAttributeEscapingTest.php` enforces it for every template.
- SSRF-PIN-01: `PanelDnsResellerApi::request()` resolves the host once per client
  (`resolveHost()`), refuses private/reserved IPv4 before sending and pins cURL with
  `CURLOPT_RESOLVE`. The callers' `gethostbyname()` checks are fail-fast only.
- DOMAIN-SVC-01: `serviceForDomain()` picks the client's DNS service for domain hooks:
  candidates have a sub-client and the option ticked; several → the one with the domain's
  `orderid`, else none (logged). Never `->first()` without a rule.

### Usage update

- **Usage columns (USAGE-SRV-01, USAGE-OPTIN-01).** `UsageUpdate` runs once per server with no
  service in `$params`; `usageUpdate()` writes `tblhosting` itself. The figures are counts, not
  MB: write them only for products with `configoption13` ticked and an empty
  `tblproducts.overagesenabled` ('0' is not off, WHMCS has billed it). Never write 0 for a
  reading that failed.

### Customer pages and wording (v1.10.0)

- LANG-01: every customer text is a key in `lang/english.php`, read with `PanelDnsResellerLang::t()` or
  `$dns_t` in a template. Add a new key to all seven files in the same commit; `LanguageTest`
  compares keys, `:word` places and examples, and finds a literal in a template or on a page.
  Texts for staff, logs and cron are English, in the code.
- CLIENT-TEXT-01: nothing a customer reads, or finds in the page source or a download, names
  PanelDNS. An API
  message goes through `PanelDnsResellerText::forApiError()`, and one it does not know that
  contains jargon becomes a neutral line, with the original in the module log.
  `tests/CustomerTextTest.php` renders every template and fails otherwise.
- Pages use the theme's own Bootstrap 3/4 classes plus `templates/client/dns.css`. Every rule starts
  with `.dnsm`, sizes are em or px (rem is 10px in Bootstrap 3) and nothing is loaded from
  elsewhere: icons are drawings in the CSS. `dns.js` reads the theme's `.btn-primary` colour
  and whether the page is dark; status colours are our own, in a light and a dark set. No
  inline event handlers: behaviour is in `dns.js`, and every page works without it.
- STAFF-CARD-01 (v1.11.0): `adminServicesTabFields()` returns one field with a card. What goes into
  `PanelDnsResellerStaffCard::card()` as HTML is escaped before; `status` is escaped there. The first
  part of `lib/staff.css` is the same as `dns.css`: change both. `StyleTest` compares them and
  checks the scope, the contrast and the icons.
- PANEL-FIRST-01 (v1.11.0): "Open DNS control panel" comes first and "Quick edit" (the pages in WHMCS)
  second, in the overview, `CustomActions`, and the domain page and its menu. The menu item goes through
  `customAction=sso`, so a failed sign-in shows our page with Quick edit. `customAction=portal` takes
  `zone` or, from the domain page, `dnsdomain`. Old customAction names and the ids `managedns` /
  `Manage DNS` stay: customers and themes have them.
- ZONE-HEAD-01 (v1.11.0): the pages of one domain get `zone_head` (status and which tabs there are)
  from `EmbeddedDnsManager::page()`; a new page of a domain goes in its list and gets the same band.
- REDIRECT-02: a successful POST ends in a redirect (`$redirect` is the test seam). A failed one
  renders the form again with the typed values and stays in edit mode.
- A new customer page needs an entry in `EMBEDDED_ACTIONS`, in `CustomerTextTest::pageProvider()`
  and in `TemplateAttributeEscapingTest::hostilePageProvider()`.
- ZONE-SERVER-01: `createZone()` never sends `provider_id: null` (PanelDNS reads that as "on no
  server"). A 201 with `provider_id: null` keeps the zone, tells staff and shows "Not live yet".
- 202 on a record write means approval is pending: never say it was saved (APPROVAL-01).
- Product options are stored by position: 13 usage, 14 DNS Server ID, 15 records. Append only;
  24 at most. `ZoneOwnershipTest` pins the positions.
- SYNC-ID-01: the sub-client id is also written to `tblhosting.username` for Server Sync: on Create,
  and by the drift sync when it differs. Read it from Dedicated IP only.
- Bulk Sync is a service button because WHMCS has no server-level button for server modules. It
  checks the admin's permission itself and fails closed.

### Records, copying, email and nameservers (v1.10.0)

- RECORD-FORM-01: every record from a customer goes through `PanelDnsResellerRecord` (fields, checks,
  one value line), from the form, a copy or the email setup alike. INPUT-ENC-01: WHMCS does not
  document whether it HTML-encodes `$_POST`. Forms with free text send the probe field `enc`;
  read those texts with `EmbeddedDnsManager::typed()`.
- RECORD-NOTE-01: a record's `comment` is documented by PanelDNS as shared with the sub-client. A
  zone's `notes` belong to the reseller: never show them.
- SCAN-01: `PanelDnsResellerLookup` asks the system resolver only, for the fixed names of the
  zone, with limits on time, lookups and rows. The found list stays in the session and the form
  sends row ids; never read a record from that form. One press adds at most 20 records: the
  API limit is shared by all customers.
- EMAIL-SETUP-01: values and their sources are in `PanelDnsResellerEmailSetup`. One SPF record at
  most: extend it, or refuse when there are several. The form carries a hash of the preview;
  recompute the plan on submit and refuse when it differs.
- NS-CHANGE-01: `DomainUpdateNameservers` runs only when `nameserverPlan()` says so: exactly one
  Active `tbldomains` row of this client (`configoption12` does not count), zone live on a server,
  two or more nameservers from PanelDNS, and owner or `managedomains`. Anything unknown is a
  refusal. The plan is made again on submit.
- History, redirects, certificates and lookups are in `PanelDnsResellerZonePages`. A 404 or 403 hides the
  feature quietly (`offered()` remembers it); never an error on a customer page. Every change a
  customer makes goes through `customerWrite()`, which sends `X-PanelDNS-On-Behalf-Of: sub-client`.
- REDIRECTS-01: never ask `/url-redirects` without a checked `zone_id`: a blank one lists the whole
  organisation on some versions. Send `zone_id` on every write, and compare the redirect's own
  first. Never show `verification`, `dns_target` or a raw 422 to a customer.
- METRICS-01: a count that was not read in full is not reported, never 0, because it can be billed.
  Tenants are keyed by Username only, the field in `ListAccountsUniqueIdentifierField`; never by the
  domain, which the customer types. A username that two services share is reported for neither.
- STAFF-VIEW-01: `AdminServicesTabFields` runs on every view of the page, so nothing is loaded without
  the `paneldnsview` parameter. Read only.
- RESYNC-01: Resync Status is `DriftSync::runOne()`, so it follows `decide()` like the cron.
- ORDER-ZERO-01: an ordered limit fails towards the product's own. Only the option value `unlimited`
  removes it (`orderedLimit()`); 0, blank, negative and other text never do, because a Quantity
  option starts at 0. Read `configoptions` only, never `customfields`.

### Shared files — keep in sync with paneldns-whmcs

The following files exist in BOTH repos and must be kept in sync manually:

| File | Source of truth |
|------|----------------|
| shared/PanelDnsApi.php | paneldns-whmcs |
| shared/LicenceCheck.php | paneldns-whmcs |
| shared/DriftSync.php | paneldns-whmcs |
| shared/WelcomeMail.php | paneldns-whmcs |

When any of these files change in paneldns-whmcs, copy the updated version here and
commit with the message: "sync: update shared/{filename} from paneldns-whmcs"

The copies here differ by design in their class names (`PanelDnsReseller*`, with
`class_exists()` guards). **v1.9.3 changed `shared/` here first** (getLegalVersion against
the reseller endpoint, error/429 parsing, `getAllPages()`, `findSubClientByEmail()`,
redacted transport errors, deep log scrubbing, DriftSync scoped to this module, the
LicenceCheck guard and failure reasons; WelcomeMail's array `customvars` mirrors
paneldns-whmcs PR #1) — reconcile these with paneldns-whmcs. **v1.9.6 ported paneldns-whmcs 1.1.4** into `shared/`:
- `parseId()` / ID-STRICT-01 (99bf546) and the DRIFT-TRUTH-01 drift policy (8192eab)
  into `DriftSync.php`;
- LOG-REDACT-01 (f526b01): `login_url`/`sso_url` redacted whole, cut tokens masked,
  `replaceVars()` with an 8-character minimum, public `redactResponse()`, into
  `PanelDnsApi.php`.

**Changed here first, still to go back to paneldns-whmcs:**
- `DriftSync.php`: 404 handling (DRIFT-404-01; there a 404 still terminates).
- `PanelDnsApi.php`: SSRF resolve-once-and-pin (SSRF-PIN-01, `resolveHost()` seam).

**v1.10.0, built in both repos at the same time, compare before the next copy:** `serverKey()`
(KEY-READ-01) in `PanelDnsApi.php`; `runOne()` (RESYNC-01) and the licence text (LICENCE-TEXT-01),
only here; the run cursor (DRIFT-CURSOR-01) and the
`[paneldns-drift:suspended-by-sync]` marker (DRIFT-MARK-01) in `DriftSync.php`; the service-page
link and failure text (WELCOME-LINK-01) in `WelcomeMail.php`.

The User-Agent version differs by design (UA-VERSION-01, v1.9.9): here `PanelDnsApi.php`
requires the module's own `lib/PanelDnsResellerModule.php`; paneldns-whmcs reads
`PanelDnsPlatformModule::VERSION` (its `shared/PlatformModule.php`). Do not copy either over
the other.

Every module path reads Dedicated IP through `parseId()`; never `(int)`.

build.php copies `shared/*.php` into `modules/servers/paneldnsreseller/lib/` (gitignored)
and refuses to build if any `require` leaves the module folder. Module code must only
ever require `lib/` files. The test bootstrap does the same copy and loads the module
through that layout.

## Architecture

- **Module type:** WHMCS Server Module (provisioning)
- **API used:** PanelDNS `/api/v1` (Sanctum Bearer token, reseller-scoped)
- **Auth:** Bearer token stored as encrypted WHMCS server credential
- **No Composer namespaces** — plain PHP, require_once loading

## Key Files

- `modules/servers/paneldnsreseller/paneldnsreseller.php` — main module file
- `modules/servers/paneldnsreseller/hooks.php` — WHMCS hooks (cron, domain, addon, client edit)
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerService.php` — API service layer
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerHooks.php` — hook logic
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerMigration.php` — module-name migration
- `modules/servers/paneldnsreseller/lib/EmbeddedDnsManager.php` — client area zone/record UI
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerSetupPages.php` — copy records, email, nameservers
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerRecord.php` — a record: fields, checks
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerLookup.php` — DNS lookups
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerEmailSetup.php` — Google and Microsoft records
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerZonePages.php` — history, redirects, certificates
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerStaffView.php` — domains and records for staff
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerMetrics.php` — counts for WHMCS Usage Billing
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerLang.php`, `lang/*.php` — customer texts
- `modules/servers/paneldnsreseller/lib/PanelDnsResellerText.php` — record wording, API message translation
- `shared/PanelDnsApi.php` — HTTP client for /api/v1
- `shared/LicenceCheck.php` — licence verification
- `shared/DriftSync.php` — daily drift sync logic
- `shared/WelcomeMail.php` — welcome email helper

## PanelDNS API compatibility

Needs **PanelDNS 3.106.1 or later** for Terminate to remove a sub-client's zones (earlier
servers leave them live as org zones); otherwise compatible with v3.5.x and later. Checked
against the **v3.152.0** API (`effective` nameservers need 3.152.0; older servers fall back).
Consent stamping needs v3.48.0+ (`GET /api/v1/legal-version`). Tokens minted before
v3.98.0 have no org binding (PanelDNS falls back to the owner's first org) — re-mint them.

API facts the module depends on (re-check when PanelDNS changes):

- `/api/v1/sub-clients` and `/api/v1/zones` page at a **fixed 50** and ignore `per_page`;
  `/zones/{id}/records` honours `per_page` 1–500. Page by `meta.total` (`getAllPages()`).
- `POST /zones/{id}/import` takes `zone_file` (max 51,200 characters: Laravel's `max` counts
  a string with `mb_strlen`, so count with `mb_strlen` too, IMPORT-CHARS-01) and returns
  `data: null`.
- `DELETE /sub-clients/{id}` (3.106.1+) deletes the sub-client's zones, then the row;
  Panel Sync zones go back to the org; 502 and the sub-client kept if a zone delete fails;
  `data.zones_deleted`, optional `warning`. Before 3.106.1 it deleted only the row. There is
  no call that suspends a sub-client's zones.
- `DELETE /zones/{id}` can answer 200 with a top-level `warning` (DNS server refused; the
  zone is deleted in PanelDNS and the nightly purge retries).
- `GET /org/nameservers` returns `nameservers`, `verified`, `soa_email` and (3.152.0+)
  `effective`, `effective_source`. The zone resource carries `nameservers` (its delegation).
- `PATCH /sub-clients/{id}` accepts only `name`, `status`, `zone_limit`, `max_records`
  (email is fixed; `locale` is not accepted, despite the v3.22.0 column).
- `POST /sub-clients` requires the email unique per org (422 `errors.email`) and a
  password of 12–255 characters if one is sent. Newer servers take `same_client_as_sub_client_id`
  instead of both; an id that cannot be used is 422 `reason: same_client_unavailable`. The new
  sub-client has the first one's email, so an email lookup must prefer the one without that field.
- `/zones/{id}/changes`, its `/undo`, `/url-redirects?zone_id=`, `/zones/{id}/expiry` and
  `/zones/{id}/query-logs/summary` answer 404 where the version or plan has no such feature.
- `GET /legal-version` returns `version` at the top level, not under `data`.
- `GET /token` (newer servers; 404 otherwise, then skipped) describes the token: `scopes`,
  `restricted`, `days_left`, `default_dns_server`. Ordinary tokens live 90 days; `billing` preset
  tokens up to 365, with an IP allowlist.
- `POST /zones` without `provider_id` uses the org's default server; an explicit null means none.
- `POST /sub-clients/{id}/sso-token`: use `login_url` as given.
- `SubClientApiResource` has no consent fields (`requires_consent`, `portal_sso_url`).
- Errors: `{ok:false, error}`, Laravel `{message, errors}` (422), bare `{message}` (401,
  the API-off 403, the IP-allowlist 403); 429 carries `Retry-After`. Plan limits 60 / 300 /
  1,200 per minute per org; 60 failed authentications per minute per IP.

## Release Process

GitHub Actions builds `paneldns-reseller-whmcs-X.X.X.zip` on tag push (tests first).
Bump `PanelDnsResellerModule::VERSION` in `lib/PanelDnsResellerModule.php` (the module
constant and the User-Agent read it, UA-VERSION-01), the default in `build.php`, CHANGELOG,
README and this table together; `tests/UserAgentVersionTest.php` checks build.php and the
CHANGELOG. Keep the User-Agent prefix `paneldns-whmcs/`: PanelDNS (3.178.2+) names the
integration from it. `.github/workflows/ci.yml` runs the tests (PHP 8.2 to 8.5), `php -l` and a
check of the ZIP on every pull request and push to `master`. Its actions are pinned by commit SHA.
