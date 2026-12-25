# Changelog

All notable changes to the PanelDNS Reseller WHMCS Module are documented here.

---

## [1.11.1] — 2026-12-25

Corrections to copying a domain's records and to email setup. No settings change, and nothing has to
be done after the upgrade.

### Fixed

- **Copy records: a `*` record is copied once (SCAN-STAR-01).** With a `*` CNAME or a `*` TXT record, the list also
  had a record for each email name that was asked about, such as `_dmarc` and `selector1._domainkey`.
  With a `*` that has several addresses, it could have `www`, `mail` and others as records of their own,
  because a DNS server may give the addresses in another order each time. A `*` TXT record is now in the
  list itself.
- **Email setup: one entry for the email service in the SPF record (SPF-QUALIFIER-01).** When the record had the
  service with `?`, `~` or `-` in front, a second entry was added after it, which has no effect. The
  entry is now replaced by the plain one.

### Changed

- **Copy records adds at most 20 records at a time (SCAN-LIMIT-01).** The page says how many are left, and they
  stay ticked for the next press. PanelDNS's limit of calls per minute is shared by all your customers.

## [1.11.0] — 2026-12-25

A new look for the customer's DNS pages and the staff parts of the service page, and **the main button
for customers is now "Open DNS control panel"**. What the pages can do has not changed, and no
settings change. If you changed the module's templates, make your changes again in the new ones.

**Before you upgrade:** more customers will now see the address of your DNS control panel. If you have
not set up your own portal address, do it first (INSTALL.md, Step 3).

### Changed

- **The DNS control panel comes first (PANEL-FIRST-01).** On the service page, in its menu and on each domain's
  page in WHMCS, **Open DNS control panel** is the main button. The DNS pages inside WHMCS are the
  second one, **Quick edit** (was Manage DNS); nothing in them was removed. From a domain's page the panel
  opens at that domain, or offers to add it when it is not there yet.
- Every DNS page inside WHMCS has a button to the control panel, on a phone too. When the panel cannot be
  opened, the message offers Quick edit.
- Who may see the buttons has not changed, and links in bookmarks and emails keep working.
- **Customer pages.** A band at the top names the domain, says how it is doing and has the main
  button. Below it, one row of tabs leads to every page the domain has: records, nameservers, email
  setup, redirects and history. Records, redirects and changes read as "what, name, value"
  lines, with the domain part of a name dimmed. On a phone each line becomes a card and the
  tabs scroll sideways.
- **Records come first on a phone (PHONE-FIRST-01).** The nameservers a domain needs and a certificate
  that needs attention are one line each above the records, and open to the full text. Download
  records, Import and Delete domain are behind **More**, beside Add a record. All of it works without
  JavaScript. On a wider screen nothing is folded.
- **The colours are your theme's.** Buttons, tabs and icons take the main colour of your WHMCS theme,
  on light and dark backgrounds, and follow a theme switch while the page is open. Nothing is
  loaded from another website.
- **Service page in the admin area (STAFF-CARD-01).** The rows of the PanelDNS part are one card: status,
  problems, usage and details, then the domains and records.
- **Fewer waits when PanelDNS is slow.** Whether PanelDNS has history and redirects is asked again
  after a minute when it did not answer, not on every page.

## [1.10.1] — 2026-12-25

Small corrections to the customer and staff pages. No settings change value, and nothing has to be done
after the upgrade.

### Changed

- **Product settings say "domains" (OPTION-NAMES-01).** They said "zones" and "sub-client" where the
  customer reads "domains". The settings keep their place and value. New names: **Domain Limit**
  (was Zone Limit), **Max Records Per Domain** (Max Records Per Zone), **Add New Domains
  Automatically** (Auto-Create Zone on Domain Order), **Remove Expired Domains Automatically**
  (Auto-Delete Zone on Domain Expiry), **Allow Domains Not in This Account** (Allow Zones for
  Domains Not in This Account).
- **Configurable Options** may be named `Domain Limit` and `Max Records Per Domain`. `Zone Limit` and
  `Max Records Per Zone` keep working, so existing orders are not affected.
- The service's admin tab says **Domains used / limit** and **Domains**.

### Fixed

- Redirects: on a wide screen the addresses broke in the middle of a word.
- Domain list and change history: dates broke over two lines.
- Email setup: the mail server field for Microsoft 365 also showed for Google Workspace. Without
  JavaScript it still shows, with its explanation.
- Nameservers: the nameservers the check found ran together on one line; they are a list now.
- Service page: the first dividing line was shorter than the others.
- Staff view of the records: long values broke in the middle of words.

## [1.10.0] — 2026-12-24

Everything a reseller needs to sell with this module and a customer needs to use it: the
customer pages are rebuilt, and the setup path says what is missing. It works with older
PanelDNS versions; what needs a newer one is marked.

> **Before you upgrade, check the names of your product addons.** Every addon whose name ends in
> **`+N Zones`** or **`+N Domains`**, whatever comes before it, now adds N domains to the DNS
> service it is on. Up to 1.9.9 only `PanelDNS +N Zones` did. If you have an addon for something
> else with such a name, rename it first.

After the upgrade, replace the welcome email (INSTALL.md, Step 5) and click **Test Connection** once.

### Added

- **Setup check (SETUP-CHECK-01).** Test Connection, and **Check Setup** on a service, now say
  what needs attention: missing token scopes, days left on the token, no default DNS server, no
  welcome email template. They fail only for what stops the module: an unreadable or refused
  token, one limited to selected domains, or one without the `sub_clients` scopes. The token
  details need a PanelDNS that has `GET /api/v1/token`; an older one skips them.
- **The customer's own domains (OWN-DOMAINS-01, ORDER-DOMAIN-01).** Customers see the other active
  domains on their account with an **Add** button. The domain of a new order is added at once
  when it is Active on the client's account and **Auto-Create Zone** is on.
- **Copy the records a domain has now (SCAN-01).** The customer presses a button, the module asks
  DNS for the common names and types of that domain, and shows what it found with tick boxes.
  Nothing is added before the customer confirms, and the page says that DNS cannot list every
  record. A lookup stops after about 8 seconds and 50 records, and stays inside the domain.
- **Change the nameservers with one button (NS-CHANGE-01).** For a domain that is Active on the
  customer's own WHMCS account and live on a DNS server: the page shows the old and new
  nameservers and asks for a confirmation, then WHMCS changes them at the registrar. Users who
  are not the account owner need the permission to manage domains. For any other domain the page
  says what to enter where. **Check now** says whether the domain points here yet.
- **Google Workspace and Microsoft 365 (EMAIL-SETUP-01).** The customer sees every change before it is
  made. An SPF record that exists is extended; there is never a second one. Microsoft's mail
  server name is different for every customer, so the page asks for it.
- **A form for each record type (RECORD-FORM-01).** SRV, CAA, TLSA and SSHFP have a field for each
  part, with one line as the other choice. New: ALIAS records, where PanelDNS allows them, and
  wrong values are explained before they are sent. It works without JavaScript.
- **Notes on records (RECORD-NOTE-01).** This is the comment of the record in PanelDNS, which your
  team, the customer and the PanelDNS portal share. Notes you keep on a domain are not shown.
- **Change history with undo (HISTORY-01).** For each domain: what changed in the last 90 days, when,
  and whether it was the customer, your team or automatic. Undo puts a record back unless it has
  changed since; the page says why when it cannot. Changes customers make here are marked as
  theirs. Needs a PanelDNS that has `GET /api/v1/zones/{id}/changes`; an older one hides it.
- **Web redirects of a domain (REDIRECTS-01),** where the PanelDNS plan includes them: add, change, switch
  off and delete.
- **Certificate end date and DNS lookups (ZONE-INFO-01)** on the records page, where PanelDNS and the
  plan give them.
- **"Open in DNS control panel" on a domain (ZONE-LINK-01)** opens the portal at that domain.
- **A second DNS service for the same client (SECOND-SERVICE-01).** It gets its own account, domains and
  limits, and opens only from WHMCS. The WHMCS client ID decides, never the email. After an
  unclear answer, Create looks for the account before it makes another. An older PanelDNS gives
  the "upgrade the existing service" message as before.
- **Seven languages (LANG-01, LANG-02).** All customer texts are in `lang/`: English, Spanish, French,
  German, Portuguese, Simplified and Traditional Chinese, chosen by the language of the
  customer's WHMCS account. All but English are machine translated.
- **Counts for WHMCS Usage Billing (METRICS-01):** DNS domains and DNS records per service. A count that
  could not be read is not reported. Nothing is charged until you set a price.
- **Domains and records for staff (STAFF-VIEW-01).** A link on the service page in the admin area
  shows them, to read only, with links to PanelDNS.
- **Search and pages (SEARCH-01)** for long lists of domains and records, by name, value, note or
  type. It works without JavaScript.
- **"Manage DNS" where customers look (MANAGE-DNS-01).** On each domain's page, in its menu, and in
  the service's quick actions (WHMCS 8.5+).
- **Product option "Records for New Domains" (`configoption15`, DEFAULT-RECORDS-01).** Records added
  to every new domain, for example your web and mail server.
- **Product option "DNS Server ID" (`configoption14`, ZONE-SERVER-01).** Puts the new domains of a
  product on a chosen DNS server. Blank uses the default server of your PanelDNS organisation.
- **Product option "Report Counts as Disk/Bandwidth Usage" (`configoption13`), off by default
  (USAGE-OPTIN-01).** The figures are counts (zones as disk, records as bandwidth), while WHMCS
  shows these fields as MB and bills them when a product has Overages Billing on. Nothing is
  written, and PanelDNS is not called, until a product ticks it. A ticked product with
  Overages Billing on is still skipped, with an Activity Log line. Untick the option before
  turning Overages Billing on, and clear the old figures: counts already written stay in WHMCS.

### Changed

- **New customer pages.** They use the classes of the WHMCS theme (Twenty-One, Nexus, Six) and work
  at 360 px, with the keyboard and with a screen reader. Deleting a domain or a record has its own
  page; a domain is deleted only when its name is typed, and an import asks for a confirmation.
- **The client area no longer names PanelDNS (CLIENT-TEXT-01).** That covers the login button (now
  "Open DNS control panel"), every page and message, the page source and downloaded zone files.
  Messages from the API are put in the customer's words; the original is in the module log.
- **The welcome email links to the service page (WELCOME-LINK-01),** not to a sign-in link that
  stopped working after 60 seconds. New merge fields `{$dns_manage_url}`, `{$dns_nameservers}`,
  `{$dns_portal_url}` and `{$dns_soa_email}`; the old ones still work. INSTALL.md has the text to
  paste.
- **Zone-pack addons can carry your own brand:** any name ending in `+N Zones` or `+N Domains`, not
  only `PanelDNS +N Zones`.
- INSTALL.md: tokens expire and how to renew them, product type *Other*, what customers see of the
  server hostname, and that a suspension does not take domains offline.

- **The sign-in button of the server opens your own PanelDNS (ADMIN-SSO-01).** WHMCS offers it for a
  server, where there is no customer to sign in as, so **Login to PanelDNS as Client** always
  failed. It is now **Open PanelDNS**. To see a customer's control panel, use **Open DNS control
  panel** on the service.
- **The service tab for staff (ADMIN-TAB-01)** says what to do when the token lacks a scope or the
  service has no account yet. Dates are readable and the status colours have enough contrast.

### Fixed

- **An ordered limit that is not a number could remove the limit (ORDER-ZERO-01).** For the
  Configurable Options `Zone Limit` and `Max Records Per Zone`, 0, a blank, a negative number or
  other text now gives the limit of the product. To sell "no limit", use the value `unlimited`;
  a zone-pack addon does not change it. Numbers work as before.
- **A priority could not be removed (PRIORITY-CLEAR-01).** A record changed from MX or SRV to another
  type kept it.
- **Resync Status only emptied a cache (RESYNC-01).** It now compares this service with PanelDNS, by the
  rules of the daily check, and says what it found.
- **Warnings that came with a new domain were dropped (CREATE-WARN-01).** They are in the Activity Log,
  and the customer is asked to check the list.
- **The licence message named a WHMCS page this module does not have (LICENCE-TEXT-01).**
- **Quotes in a value could be saved as `&quot;` (INPUT-ENC-01)** if WHMCS passes form fields on with
  HTML codes in them.
- **A new domain could be saved on no DNS server without anyone knowing (ZONE-SERVER-01).** The domain
  is kept, the Activity Log says so, and the customer reads that it is not live yet.
- **Test Connection failed for a token stored as plain text (KEY-READ-01).** WHMCS decrypts the Access
  Hash for some calls and not for others. The module now recognises the token either way, in the
  daily jobs too, and says "API key unreadable" instead of sending something that is not a token.
- **Test Connection returned a string (TESTCONN-01)** where WHMCS expects an array.
- **A missing email template or a failed send was silent.** It is now in the Activity Log, and
  **Resend Welcome Email** says why.
- **A refused form lost what was typed, an edit turned into a new record, and a refresh sent the form
  again (FORM-KEEP-01, EDIT-MODE-01, REDIRECT-02).** A form that was open too long now says so.
- **The Bulk Sync button never appeared (BULK-BUTTON-01).** It was offered through a function WHMCS
  does not have. It is now a button on every service, needs the admin permission "Perform Server
  Operations", and uses the options of the order and the active addons for the limits.
- **Server Sync matched no service (SYNC-ID-01).** The module now returns the fields WHMCS documents
  and keeps the sub-client ID in the service's Username too, replacing what was there: on Create,
  and in the daily run for existing services.
- **The record total was compared with the limit of a single domain (RECORD-LIMIT-01).** The total now
  stands alone, and each domain shows its own count. At the domain limit customers get an upgrade
  link instead of a form that fails.
- **Locked records had buttons that failed, and editing an ALIAS record could turn it into an A
  record (RECORD-LOCK-01).** They now say why they are locked, and the type is kept.
- **Turning DNSSEC off (DNSSEC-OFF-01):** customers are told to remove the DS record at their registrar
  first, and read "Waiting for your registrar" while PanelDNS waits for it.
- **"Record added" was shown for a change that waits for approval (APPROVAL-01).** It now says "Sent for
  approval".
- **Some WHMCS service passwords made the order fail (NO-PASSWORD-01).** The password is no longer sent.
- **The daily status check looked at the same 100 services every day (DRIFT-CURSOR-01).** It continues
  where the last run stopped.
- **A service the daily check had suspended was suspended in PanelDNS again after it was lifted there
  (DRIFT-MARK-01).** The check marks such a service and reports the difference instead.
- **`UsageUpdate` had no effect (USAGE-SRV-01).** WHMCS calls it once a day per server, with
  server details only, and expects the module to write `tblhosting`. The module looked for
  one service's id and returned an array nothing reads. It now finds the Active and
  Suspended services of this module on that server (stored under the current or a legacy module
  name), reads each sub-client's summary and writes `diskusage`, `disklimit`, `bwusage`,
  `bwlimit` and `lastupdate`. A failed reading leaves the service as it was, never 0, and does
  not stop the rest. Calls are paced at 50 a minute, at most 150 services per server
  per day; a larger server is covered in turn. A 429, a refused key or three connection
  failures in a row stop the run.

### Tests

914 tests, 46,463 assertions (435 tests before); most of the assertions compare the languages. New: `ServerKeyTest`, `DriftCursorTest`, `SetupCheckTest`,
`ZoneServerTest`, `BulkSyncButtonTest`, `ManageDnsLinkTest`, `DnsPagesTest`, `RecordFormTest`,
`DnsSetupPagesTest`, `StaffToolsTest`, `CustomerTextTest`, `UsageUpdateTest`, `ZonePagesTest`,
`SecondServiceTest`, `StaffViewTest`, `MetricsTest` and `LanguageTest`. The page tests render the real
templates, and one feeds every template hostile values. Tests of the old pages, texts, email and server button now expect the new ones.

---

## [1.9.9] — 2026-12-15

### Fixed — the User-Agent said 0.1.0 (UA-VERSION-01)

Every API call sent `User-Agent: paneldns-whmcs/0.1.0`, from a constant in
`shared/PanelDnsApi.php` that was never bumped. PanelDNS 3.178.2+ records which integration an
org uses from that header, so the version it saw was wrong. It now sends the module's release
version (`paneldns-whmcs/1.9.9`); the `paneldns-whmcs/` prefix PanelDNS matches is unchanged.

The version is declared once, in the new `lib/PanelDnsResellerModule.php`
(`PanelDnsResellerModule::VERSION`). `PANELDNS_RESELLER_MODULE_VERSION` and the User-Agent
both read it. It moved out of `paneldnsreseller.php` because WHMCS loads `hooks.php` (drift
sync, grace cron, domain and addon hooks) without the main module file, and those calls must
report the same version. `WHMCS_PANELDNS_API_VERSION` is gone.

### Tests

435 tests, 1,206 assertions (430 before). New `UserAgentVersionTest` (5): the request headers carry `paneldns-whmcs/<VERSION>`, PanelDNS's
`#^paneldns-whmcs/#i` pattern still matches, no second version in `shared/PanelDnsApi.php`, the
hooks path (only `lib/PanelDnsApi.php` loaded) reports the same version, and `build.php`'s
default and the top CHANGELOG entry agree. `BuildZipTest` expects the new lib file in the ZIP.

---

## [1.9.8] — 2026-11-30

Two smaller fixes found while fixing 1.9.7, each checked against the PanelDNS 3.153.0 source.

### Fixed — the import cap counted bytes (IMPORT-CHARS-01)

PanelDNS validates `zone_file` as `max:51200`, and Laravel counts a string's size in
characters (`mb_strlen`). The module counted bytes, so a zone file with non-ASCII text was
refused well below what PanelDNS accepts: 25,601 two-byte characters were "too large".
`buildImportPayload()` now counts characters and refuses invalid UTF-8 first (the client
sends JSON, and `json_encode()` cannot encode it). The form and the error say "51,200
characters" instead of "50 KB". No byte ceiling is kept: JSON-encoded, 51,200 characters are
at most about 600 KB, far under PanelDNS's 10 MB request limit (nginx and PHP) and WHMCS's
POST limits. `IMPORT_MAX_BYTES` is now `IMPORT_MAX_CHARS`.

### Fixed — the service notes were overwritten (NS-NOTES-02)

`writeNameserversToServiceNotes()` replaced the whole `tblhosting.notes` field with the
nameserver list, so a Create on a re-linked service erased the admin's notes and any
`[paneldns-grace:…]` or `[paneldns-drift:not-found]` marker. The list now sits between
`[paneldns-nameservers]` and `[/paneldns-nameservers]` at the top of the notes, and only that
block is replaced. The unmarked block earlier versions wrote ("PanelDNS Nameservers:" then
one hostname per line) is recognised and replaced, so an upgraded service does not list its
nameservers twice; lines that are not bare hostnames are kept.

### Tests

430 tests, 1,190 assertions (421 before). `EmbeddedDnsManagerTest`'s byte-counting test,
which pinned the old behaviour on purpose, now pins character counting (51,200 two- and
four-byte characters accepted, 51,201 refused, invalid UTF-8 refused). New
`ServiceNotesTest` (9): the block on empty and existing notes, replaced not stacked, found
when moved, the legacy block (LF and CRLF, after a grace marker), the grace and drift
markers kept, and a CreateAccount that keeps the existing notes.

## [1.9.7] — 2026-11-30

API parity with PanelDNS 3.152.0. Each change was checked against the PanelDNS source.
**Run PanelDNS 3.106.1 or later** (see the first item).

### Fixed — Terminate deleted Panel Sync zones (TERM-ZONES-02)

Since PanelDNS 3.106.1, `DELETE /api/v1/sub-clients/{id}` deletes the sub-client's zones
itself, and keeps the ones that belong to Panel Sync: they go back to the org instead of
being deleted from DNS. 1.9.6 (TERM-ZONES-01) listed the sub-client's zones and deleted
each one before deleting the sub-client, so it deleted the Panel Sync zones the server
keeps on purpose. TerminateAccount and the grace-period cron now make only the sub-client
call. If a zone cannot be deleted, PanelDNS keeps the sub-client and answers 502; Terminate
shows that error and can be run again, and the cron keeps its marker and retries. The
Activity Log line gives the server's `zones_deleted` count and any `warning` (zones still on
their DNS server). On PanelDNS before 3.106.1 the zones stay live as org-level zones, and
the log line says the server reported no zone count. Terminate now needs only the
`sub_clients:write` scope.

### Fixed — nameservers could be unverified white-label names (NS-EFFECTIVE-01, NS-ZONE-01)

- The overview card, the welcome email and the service notes read `nameservers` from
  `GET /api/v1/org/nameservers`: the org's configured white-label names, verified or not.
  They now read `effective` (PanelDNS 3.152.0+: the verified white-label names, else the
  server group's, else the platform defaults) and fall back to `nameservers` only when
  `effective` is absent. Product NS overrides still win. The cache key changed, so a list
  cached by 1.9.6 is not reused.
- The records page used the org-wide list for every zone. It now shows the zone's own
  `nameservers` from the zone it already fetches (its DNS provider's, else the org's),
  and the org-wide list only when the zone has none.

### Fixed — a refused zone delete said "Zone deleted." (DELETE-WARN-01)

`DELETE /api/v1/zones/{id}` answers 200 with a `warning` when the zone's DNS server refused
(PanelDNS deleted the zone and its nightly purge retries). The client now sees the
warning, in amber.

### Tests

420 tests (was 408). `TerminateZonesTest` is rewritten for the one-call Terminate (it fails
if the module lists or deletes zones itself, and covers the 502, 404, warning and
older-server cases, and the grace cron). The new `NameserversEffectiveTest` covers
`effective` versus `nameservers`, overrides, the welcome email, service notes, overview,
the records page and the zone-delete warning.

## [1.9.6] — 2026-11-18

Fixes for the Medium and Low findings of the 2026-11-18 PanelDNS security rescan
(section 08).

### Security — the nightly drift sync no longer lifts WHMCS suspensions (DRIFT-SOT-01, DRIFT-404-01)

The daily drift sync copied the PanelDNS status into WHMCS. Its own description said the
opposite. A service Suspended in WHMCS (overdue, abuse, a manual hold) became Active the
night after anyone re-activated its sub-client in PanelDNS. A Pending, unpaid order that had
a sub-client id became Active. Any "not found" (HTTP 404) answer set the service
Terminated, so putting another organisation's API token in the server's Access Hash
terminated every service in WHMCS.

WHMCS is now the source of truth for a service's status:

- Drift is only corrected towards the more restrictive state. Active in WHMCS but suspended
  in PanelDNS makes the service Suspended. Cancelled in PanelDNS makes an Active or
  Suspended service Terminated.
- Suspended in WHMCS but active in PanelDNS re-suspends the sub-client in PanelDNS. The
  WHMCS service is not touched.
- Any other difference, such as a Pending or Completed service whose sub-client is active,
  suspended or cancelled, is written to the Activity Log as "drift reported, not applied"
  for you to review. Nothing is changed. The sync never writes Active.
- A PanelDNS rate limit (HTTP 429) stops the run; the next night carries on.
- The policy is the same as paneldns-whmcs 1.1.4's (DRIFT-TRUTH-01), except that a "not
  found" never terminates here (below).
- A sub-client that PanelDNS cannot find no longer terminates the service. The service is
  logged and marked `[paneldns-drift:not-found]` in its admin notes for review.
- If most lookups on a server (three or more) come back "not found", or PanelDNS refuses
  the token (HTTP 401/403), the sync treats it as a token or organisation mistake. It
  changes and flags nothing on that server, stops calling it for the night, and writes one
  Activity Log line naming the server.

### Security — only "PanelDNS +N Zones" addons add zones (ADDON-ZONES-01)

Every addon attached to a DNS service changed its zone limit. An addon with no number in
its name added 5 zones, so a client who ordered any cheap or free addon, again and again,
got 5 more zones each time. Unsuspending an addon was not handled, so suspending and then
unsuspending it lost the zones for good. Suspending and then terminating it took them away
twice. A package change reset the limit to the product's value and wiped every addon grant.

- Only a product addon whose whole name is **`PanelDNS +N Zones`** (for example
  `PanelDNS +10 Zones`; letter case and spacing are free) adds zones. Any other addon
  changes nothing. There is no fallback number.
- The zone limit is worked out again each time, never adjusted: the product's Zone Limit
  (or the "Zone Limit" Configurable Option) plus the zones of every **active** zone-pack
  addon on the service. Create, package changes and every addon change (activated,
  unsuspended, suspended, terminated, cancelled) set the same value. Addon changes run the
  module's ChangePackage through WHMCS's `ModuleChangePackage` API.
- A product Zone Limit of 0 ("inherit the org plan") stays 0 when a zone pack is active.

### Security — DNS management follows WHMCS user permissions (WHMCS-PERM-01)

A WHMCS account can have several users, each with their own permissions. WHMCS checks the
**Perform Single Sign-On** permission before its own "Login to PanelDNS" button works. The
module's **Open full DNS Portal** button and the embedded DNS manager did not check it:
anyone who could open the product page got a full portal login and could delete zones,
including a user the account owner had invited with view-only access.

The portal button and every page and form of the embedded DNS manager now need the
signed-in user to be the account owner or to have **Perform Single Sign-On** on that
account. The module checks this with WHMCS's documented `CurrentUser`, `Client::isOwnedBy()`
and `GetUserPermissions`
([authentication](https://developers.whmcs.com/advanced/authentication/),
[GetUserPermissions](https://developers.whmcs.com/api-reference/getuserpermissions/)).
Other users see the overview (usage and nameservers) without the DNS buttons, and a
notice if they open a DNS page directly. If the check cannot be made, access is refused.

### Security — DNS management only for an Active service (SVC-STATUS-01)

The client area never looked at the service status. Whether a Suspended, Pending or
Terminated (grace period) service could still edit DNS depended only on how WHMCS drew the
page, and PanelDNS refuses changes through your API token only for a suspended zone, not a
suspended sub-client. The portal button, zone export and every DNS change now need the
service to be **Active**. Otherwise the client sees the overview with "DNS management is
not available while this service is Suspended." (or the actual status).

### Security — Terminate deletes the customer's zones (TERM-ZONES-01)

Terminate, and the nightly delete after a grace period, deleted the sub-client and reported
success. PanelDNS deletes only the sub-client itself. Its zones stay live at the DNS
provider as zones of your organisation, so a terminated customer's DNS kept resolving
indefinitely, and the name stayed blocked for whoever registered the domain next.

The module now deletes every zone of the sub-client first, then the sub-client. It lists
up to 5,000 zones and deletes only zones that belong to that sub-client. If listing or
deleting a zone fails, the sub-client is kept: Terminate returns an error naming the zone
(run it again to carry on), and the grace-period job keeps its marker and retries the next
night. During a grace period the zones keep resolving until the period ends, because
PanelDNS's API has no way to take a sub-client's zones offline without deleting them.

### Fixed — delete buttons always ask for confirmation (TPL-ATTR-01)

The **Delete** confirmations for a zone and for a record put JSON (with its double quotes)
inside a double-quoted HTML attribute. The quotes ended the attribute early, the
confirmation script broke, and the browser deleted at once: one click removed a whole zone.
The name and record type now travel in an HTML-escaped `data-` attribute that the
confirmation reads. This also closes an HTML-injection point that only the zone-name
validation was holding shut.

### Security — no DNS server detail in client error messages (ERR-LEAK-01)

The embedded DNS manager showed clients PanelDNS's error text word for word. For a zone
export or import, PanelDNS passes on the DNS server's own error (BIND over SSH, the
PowerDNS API and others), which can name internal hosts, file paths and server responses.
When PanelDNS does not answer, or answers with a server error (HTTP 5xx), clients now see
"The DNS server could not complete this request. Please try again later." and the detail
goes to the module log. PanelDNS's own messages for validation, limits and rate limits
(HTTP 4xx) are still shown. The same applies to the error of WHMCS's "Login to PanelDNS"
button.

### Security — the PanelDNS address is checked before anything is sent (SSRF-PIN-01)

The check that stops the module from calling an internal address looked the PanelDNS
hostname up once, and then cURL looked it up again to connect. A DNS record with a short
lifetime could pass the check and then point the request, with your API token, at an
internal address. A second check ran only after the request had been sent.

The API client now looks the hostname up once, refuses a private, loopback, link-local or
reserved address before sending anything, and makes cURL connect to exactly that address
(`CURLOPT_RESOLVE`). TLS still checks the certificate against the hostname. Every later
request of the same run (for example the next page of a list) uses the same address.

### Fixed — domain auto-create with several DNS services (DOMAIN-SVC-01)

Auto-create and auto-delete took "the first" active DNS service of the client, in no
particular order. A client with DNS services on two PanelDNS servers or reseller accounts
got the zone in whichever one the database returned, and auto-delete could look in the
wrong one. Now only services with **Auto-Create** (or **Auto-Delete**) ticked count. If the
client has one, it is used. If they have several, the one ordered together with the domain
is used. If none or more than one matches, nothing happens and the Activity Log says why.

### Security — a Dedicated IP that is not an id is never read as one (ID-STRICT-01)

The sub-client id lives in the service's **Dedicated IP** field, which WHMCS treats as an
IP address. The nightly jobs and hooks read it with a loose number conversion, so an
address such as `203.0.113.5` there became sub-client **203**, another customer's. The
grace-period job could delete that sub-client (and now its zones), a profile change could
rename it, domain auto-create could add a zone under it, and the drift sync could copy its
status. Every path now accepts only a plain positive whole number. Anything else is
skipped, and the grace-period job keeps its marker and logs the service for you to check.
Ported from paneldns-whmcs 1.1.4, which fixed the same problem.

### Security — SSO login links never reach the module log (LOG-REDACT-01)

Since 1.9.3 the module log already redacted secrets at any depth and masked their values.
An SSO answer's `login_url` kept its address, with only the one-time token cut out. In line
with paneldns-whmcs 1.1.4:

- `login_url` and `sso_url` values are now redacted whole.
- A token cut out of any text, such as an error page, is also handed to WHMCS to mask
  wherever it appears.
- Values shorter than 8 characters are no longer used for masking, because masking every
  occurrence of a short string garbles the log entry. They are still redacted by key.
- A response that cannot be re-encoded is not logged at all.

The module still receives the real link.

### Shared code — kept in step with paneldns-whmcs 1.1.4

`shared/DriftSync.php` and `shared/PanelDnsApi.php` are twins of paneldns-whmcs's files.
This release ports that module's 1.1.4 changes into them, keeping this module's class
names:

- Strict ids: from paneldns-whmcs 99bf546.
- Drift policy: from 8192eab. The 404 handling differs on purpose (see above).
- Log redaction: from f526b01.

paneldns-whmcs does not have the SSRF address pinning or the drift sync's 404 handling
added here.

### Upgrade notes

- **Rename zone-pack addons.** Only addons named `PanelDNS +N Zones` add zones now.
  Rename any other zone-pack addon (for example `Extra 25 Zones` becomes
  `PanelDNS +25 Zones`) under **Setup → Products/Services → Product Addons**. The next
  addon change or package change on each service then sets the right limit. Existing limits
  are not changed by the upgrade itself.
- **Users of a client account** need **Perform Single Sign-On** to manage DNS in the client
  area. Account owners are not affected. Owners grant it under **Account → User
  Management**.
- After the first nightly run, search service notes for `[paneldns-drift:not-found]` and
  the Activity Log for `drift sync` and `drift reported, not applied`. Before 1.9.6, those
  services would have been terminated or re-statused.
- A service with an IP address (or anything but the sub-client id) in **Dedicated IP**
  is now skipped by every nightly job and hook. If the Activity Log says a grace-period
  service's "Dedicated IP is not a sub-client id", put the right id in or remove the
  `[paneldns-grace:…]` marker from its notes.
- No database changes.

---

## [1.9.5] — 2026-11-18

### Security — a customer can only add zones for their own domains

All of a reseller's customers share the reseller's nameservers, and those nameservers answer
from the most specific zone they hold. Up to 1.9.4 any customer could create a zone for
any name that passed the syntax check. That included `shop.victim.com` under another
customer's zone, and `victim.com` itself before its owner had added it, so the customer
could take over another customer's names: their mail, their TLS certificates, or a phishing
copy of their site. PanelDNS only refused an exact duplicate in the org.

- **Client-area zone create (ZONE-OWN-01, critical).** **Add Zone** now accepts a name only
  when it is a domain that is **Active** on the customer's own WHMCS account (Domains,
  exact name, any letter case). A domain whose transfer is still pending is refused until
  WHMCS marks the transfer complete. The service's own Domain field does not count: the
  customer types it on the order form ("use my existing domain") and WHMCS never checks it.
- **New product option: Allow Zones for Domains Not in This Account (ZONE-OWN-02).** This is
  `configoption12`, **off by default**, and existing products are off after the upgrade. Tick
  it on products whose customers host domains registered elsewhere. When it is on, any name
  is allowed unless it equals, contains or sits inside a zone that belongs to someone else:
  another sub-client, or the reseller's own org-level zones. The module checks this against
  the reseller's zone list, following every page, in at most three listing calls whatever
  the depth of the name. If a lookup fails, the name is refused ("try again in a few
  minutes"). With the option on, a customer can still add a zone for a domain nobody has
  added yet. That zone takes over the domain's DNS once the domain points at your
  nameservers, so leave the option off unless you need it.
- **No leak of other customers' zone names (ZONE-OWN-03).** A 409 from PanelDNS ("Zone already
  exists."), or a 422 because the name is taken or overlaps another zone (a `name` field
  error, an "already exists" or "unavailable" message), now shows the customer only
  **"This zone name is unavailable."** Before, that 409 told a customer which names other
  customers host. Every refusal is written to the WHMCS **Activity Log** with the reason and
  PanelDNS's own message, for the admin. Other errors are shown as before, such as
  "Sub-client zone limit reached".
- **Auto-create on domain transfer (ZONE-OWN-04).** Auto-create used the
  `AfterRegistrarTransfer` hook. WHMCS documents it as running when the registrar function
  finishes, "regardless of success state": that is when the transfer is *submitted*,
  even if it then fails. Ordering a transfer of someone else's domain therefore created
  that domain's zone. The module now uses `DomainTransferCompleted`, which WHMCS runs when
  its domain sync cron marks the transfer completed
  ([WHMCS hook reference](https://developers.whmcs.com/hooks-reference/domain/)).
  Registration still uses `AfterRegistrarRegistration`, which runs only after a
  successful register command. Both now also check that the domain is on that client's
  account in a live status (not Cancelled, Fraud, Transferred Away or Expired) before
  creating the zone. A skipped auto-create is logged.

PanelDNS itself is gaining the same overlap refusal across tenants and sub-clients. The
module's check does not depend on that change: it applies to any PanelDNS version this
module supports.

### Security — paying an invoice no longer re-activates suspended services (PAY-02)

Since 1.5.0, `hooks.php` registered an `InvoicePaymentSuccess` hook (PAY-01). On any
payment by a client, it set every Suspended service of this module for that client to
active in PanelDNS and wrote Active into the WHMCS service. It did not check which invoice
was paid (an Add Funds invoice counted), why the service was suspended (abuse, a manual
hold), or whether other invoices were still overdue. A customer suspended for abuse would
get DNS editing and portal sign-in back by paying any small invoice.

WHMCS has no hook called `InvoicePaymentSuccess`. Its
[hook reference](https://developers.whmcs.com/hooks-reference/invoices-and-quotes/) has
`InvoicePaid`, `InvoicePaidPreEmail` and `AddInvoicePayment`, which pass the invoice id
and not the client id. So the hook should never have run, and up to 1.9.2 it could not
have acted anyway (MODULE-NAME-01). It is **removed, not renamed**, because WHMCS already
does this job correctly:

- With **Setup → Automation Settings → Enable Unsuspension** on, paying an overdue invoice
  unsuspends a service that WHMCS suspended for non-payment (reason "Overdue on Payment").
  WHMCS does this at payment time, through the module's **UnsuspendAccount**, which
  re-activates the sub-client. A service suspended by hand with a custom reason is not
  unsuspended
  ([Billing Logic](https://docs.whmcs.com/billing-and-invoicing/billing-logic),
  [Automation Settings](https://docs.whmcs.com/system/automation/automation-settings)).
- `InvoicePaid` runs after those automation tasks, so a module hook there could only
  repeat or overrule what WHMCS decided.

The 1.5.0 entry said a client who paid would otherwise stay suspended until the nightly
drift sync. That was not so: WHMCS unsuspends at payment, and the drift sync never
re-activates a sub-client in PanelDNS.

### Upgrade notes

- After the upgrade, a customer can no longer add a zone for a domain that is not on their
  WHMCS account. If your customers host domains registered elsewhere, tick **Allow Zones
  for Domains Not in This Account** on those products. It is the last option on the
  product's Module Settings tab.
- Zones that already exist are not touched. To find squatted names from before 1.9.5, look
  in PanelDNS for zones whose name is a subdomain of a zone held by a different sub-client,
  and for zones whose domain is not on that customer's WHMCS account.
- To have DNS services unsuspended when their overdue invoice is paid, turn on **Enable
  Unsuspension** in **Setup → Automation Settings**, as for any other product. Give every
  suspension that is not about billing (abuse, ID checks) your own reason, so no payment
  lifts it.

---

## [1.9.4] — 2026-11-18

### Security — no account linking by email or client-supplied data

WHMCS does not verify the email address a client signs up with, so anything a client
typed is attacker-controlled. The sibling operator module had a critical account-takeover
bug of this kind: an existing PanelDNS account was reused because its email matched, and
"Login to PanelDNS" then signed the customer in as that other person. This module had
three paths of the same class. A service is now linked only to the id PanelDNS issued for
it, stored in the service's admin-only **Dedicated IP** field; nothing links on email.

- **Bulk Sync linked by email (NO-EMAIL-LINK-01, critical).** For each unprovisioned
  service, Bulk Sync Sub-clients looked the client's email up in PanelDNS and, if a
  sub-client had it and no other live service used it, stored that sub-client's id on the
  service. A client who set their WHMCS email to someone else's address became that
  person in PanelDNS after the next Bulk Sync: Login to PanelDNS, the client-area portal
  button and a resent welcome email all minted SSO for the victim's sub-client, and
  Suspend/Terminate acted on it. Bulk Sync now never links — an email match is listed under
  **Needs review (not linked)** with the service and sub-client ids, and the service is
  left alone. Linking is a per-service admin step (enter the id in Dedicated IP and run
  Create) after confirming who owns the sub-client. Creating sub-clients for services with
  no match is unchanged. The summary line is now
  `Created: N | Needs review (not linked): N | Skipped (already provisioned): N`.
- **CreateAccount re-linked on a duplicate email (NO-EMAIL-LINK-02).** On PanelDNS's 422
  "email already taken", 1.9.3 re-activated and linked the existing sub-client when its
  id sat on a terminated service of the same WHMCS client. That id could itself have come
  from an email link (above), so a mis-link the admin had terminated came back with the
  next order. A duplicate email now always fails CreateAccount with a message naming the
  sub-client and the service it belongs to; nothing is linked, re-activated or emailed. A
  re-order after cancellation is re-linked by the admin (Dedicated IP + Create).
- **Sub-client id read from a product custom field (NO-EMAIL-LINK-03).** The id was read
  from a product custom field named `paneldns_sub_client_id` before Dedicated IP. A
  product custom field that is not Admin Only can be filled in on the order form, so a
  client could name any sub-client id in the org and Create, SSO, Suspend and Terminate
  acted on it. The module never wrote that field and no documentation mentioned it; it is
  no longer read. Dedicated IP must now be a positive whole number to count as linked.
- **Grace period vs. a re-linked sub-client.** Because re-linking a re-order is now a
  manual step, the old terminated service keeps its grace-period marker. The nightly grace
  cron now checks first: if another live service of this module on the same PanelDNS host
  uses the sub-client, it is not deleted and the stale marker is removed.

Not affected: ClientEdit sends only `name` to the stored sub-client id and never re-resolves
by email; the drift sync, domain, addon and payment hooks and the embedded DNS manager all
act on the stored Dedicated IP id; ListAccounts only lists (WHMCS matches its results on
Dedicated IP). This module calls only the reseller API (`/api/v1`) — the platform API's
`owner_email_exists` / `user_email_exists` / `sso_refused_platform_admin` refusals
(PanelDNS 3.104.1) cannot reach it.

### Upgrade notes

- If you created a product custom field named `paneldns_sub_client_id` and filled it in by
  hand, copy each value into that service's Dedicated IP field — the custom field is ignored.
- If you ran Bulk Sync on 1.9.3 or earlier, review services it **Linked**: for each, check
  that the sub-client's email in PanelDNS belongs to that WHMCS client (the admin service
  tab shows the sub-client email). Clear Dedicated IP on any that do not.

---

## [1.9.3] — 2026-11-08

### Upgrade notes — the module was renamed

- **Module name is now `paneldnsreseller` (MODULE-NAME-01).** The folder was `paneldns-reseller`
  while every function was `paneldns_reseller_*`; WHMCS calls `<folder>_<Function>`, so it could
  call none of them, and WHMCS module names must be one lowercase word ("Choosing a Name",
  developers.whmcs.com). Folder, main file (`paneldnsreseller.php`), every function prefix and
  every `servertype` filter now use `paneldnsreseller`; the display name is unchanged.
  **Delete the old `modules/servers/paneldns-reseller/` folder** after uploading.
- **Automatic migration.** `lib/PanelDnsResellerMigration.php` rewrites `tblproducts.servertype`
  and `tblservers.type` from `paneldns-reseller` / `paneldns_reseller` to `paneldnsreseller`
  through Capsule — idempotent, run on `AdminAreaPage` behind two existence checks (once per
  request) and at the start of `DailyCronJob`. WHMCS only loads a provisioning module's
  `hooks.php` once a product using it has been saved, so INSTALL.md also gives the two `UPDATE`
  statements and asks you to save each PanelDNS product's Module Settings once.
- The sibling operator module is renamed to `paneldnsplatform` at the same time and now
  reconciles only its own services, so this module's drift sync is scoped to its own too
  (DRIFT-SCOPE-01) — it used to reconcile both modules' services. Every servertype filter
  matches `paneldnsreseller` plus the legacy spellings, so hooks keep working before the
  migration has run; none of them touches a platform-module name.
- **Re-check the API token's scopes** — see INSTALL.md → "Which feature needs which scope".

### Fixed — breaking defects

- **The release ZIP could not load (BUILD-ZIP-01).** Since 1.4.1 `PanelDnsResellerService.php`
  and `hooks.php` required `__DIR__ . '/../../../shared/…'` — i.e. `modules/shared/`, which the
  ZIP does not contain — so the module fataled on load. Everything now requires the `lib/`
  copies that `build.php` produces, and `build.php` refuses to build if any `require` points
  outside the module folder. A new test builds the ZIP, checks every require resolves inside
  it, and loads the module file and `hooks.php` from the extracted ZIP in a fresh PHP process.
- **`getLegalVersion()` was missing from the shipped client (CONSENT-R-01).** It existed only in
  an uncommitted `lib/` copy, and `build.php` overwrites `lib/` from `shared/`, so every
  CreateAccount died with "Call to undefined method". It is now in `shared/PanelDnsApi.php`,
  against `GET /api/v1/legal-version` — which answers `{"ok": true, "version": "…"}` with the
  version at the top level — and soft-fails to `''` so provisioning continues without the
  consent fields.
- **Zone import sent the wrong field (IMPORT-01).** The module posted `bind`; PanelDNS's
  `POST /api/v1/zones/{id}/import` requires `zone_file` (max 51,200), so every import failed
  with 422. It also read a `data.imported` count the endpoint never returns (`data` is `null`).
  The form now sends `zone_file`, caps it at 50 KB with a clear "split the file" message (was
  512 KB, so anything over 50 KB was rejected by PanelDNS anyway), and reports success without
  an invented count. The import page no longer claims the import is additive — PanelDNS hands
  the file to the zone's provider, which may replace existing records.
- **Embedded DNS manager was unreachable (CLIENT-ROUTE-01).** Its links used
  `modop=custom&a=<page>`, which makes WHMCS call a module function per page that never existed
  (and could not, for the hyphenated names), and the dispatcher read `$params['customAction']`,
  which WHMCS never sets. Pages are now selected with `?customAction=<page>` (the WHMCS sample
  module's pattern) and every template link and form uses it; `ClientAreaAllowedFunctions` was
  removed. `do-*` actions now require POST.
- **DNSSEC toggle never ran (DNSSEC-02):** `do-dnssec-toggle` was missing from the client-area
  dispatch list.
- **Admin service tab crashed when a limit was set.** The usage bars' `sprintf` format
  contained a bare `100%;`, which PHP 8 rejects with `ValueError: Unknown format specifier ";"` —
  i.e. on every service with a zone or record limit.
- **Hooks never acted (MODULE-NAME-01).** The domain, addon, client-edit and payment hooks
  filtered on `servertype = 'paneldns_reseller'`, a name no product carried.

### Fixed

- **Paging (PAGING-01).** PanelDNS pages `/api/v1/sub-clients` and `/api/v1/zones` at a fixed 50
  and ignores `per_page`. ListAccounts asked for 100 and stopped on the first short page, so the
  WHMCS Sync tool only ever saw 50 sub-clients; the client-area zone list and import picker
  showed at most 50 zones. A new `getAllPages()` follows `meta.total` (ListAccounts up to 5,000
  sub-clients, a client's zones up to 1,000, records up to 10,000 at 500 per page); a failed page
  makes ListAccounts fail rather than return a partial list. The admin tab shows "… and N more"
  from `meta.total`, and the domain-delete hook looks the zone up with `?name=` across pages.
- **Same email, second service (DUP-EMAIL-01).** PanelDNS requires a sub-client email to be
  unique per org, so CreateAccount failed with a bare "HTTP 422". On that 422 the module now
  looks the email up (exact match, all pages, org id checked against the token's org) and:
  links back automatically only when the sub-client belonged to a **terminated service of the
  same WHMCS client** (re-order after cancellation — the old service's pending grace delete is
  cancelled); otherwise it links nothing and says why — "this client already has a PanelDNS
  account on service #N (one sub-client per email)", "linked to another client's service", or
  "not linked to any service; enter its ID in Dedicated IP and run Create if this client owns
  it". An existing sub-client is never linked on email alone (WHMCS does not verify client
  emails), and Bulk Sync no longer links a sub-client that another live service already uses.
- **Grace-period cron (GRACE-03/04/05).** It had no servertype filter, so it could act on any
  module's Terminated service carrying the marker; it now filters to `paneldnsreseller`. It
  ignored the delete result and cleared the marker even when PanelDNS refused; the marker is now
  cleared only on success (or 404, already gone), and the failure is logged for retry. The
  marker is appended to the service notes instead of overwriting them, and removed on its own.
- **ClientEdit sent fields PanelDNS ignores (CLIENT-SYNC-02).** `PATCH /api/v1/sub-clients/{id}`
  accepts `name`, `status`, `zone_limit`, `max_records`; the hook also sent `email` and `locale`,
  which were silently dropped. It now sends only `name` (capped at 128), for every active or
  suspended service of the client, and logs a failed sync.
- **SSO buttons never redirected (SSO-REDIRECT-01).** `ServiceSingleSignOn` /
  `AdminSingleSignOn` returned `redirectUrl`; WHMCS reads `redirectTo`
  (developers.whmcs.com/provisioning-modules/single-sign-on/).
- **Welcome-email merge fields could arrive empty (MERGE-VARS-01).** `customvars` was sent to
  `SendEmail` as `base64(json_encode(…))`, which is neither of the forms WHMCS documents (an
  array, or `base64(serialize(…))`). It is now a plain array, as in paneldns-whmcs.
- **Secrets in the module log (LOG-SCRUB-01).** Only top-level request keys were redacted, the
  response was logged raw — an SSO `login_url` carries a live one-time token — and the
  replace-vars argument of `logModuleCall()` held key *names* ('password', 'token'), so WHMCS
  masked those words rather than any secret. Requests and responses are now scrubbed at any
  depth (any `*password*`, `*token*`, `*secret*`, `api_key`, `authorization`, `access_hash`,
  `private_key` key, plus `?token=` / `?password=` style parameters inside strings), and
  replace-vars carries the secret *values* (the API key and every value found under such a key).
- **Re-consent banner removed (CONSENT-R-04).** It read `sub_client.requires_consent` and
  `portal_sso_url`, neither of which PanelDNS's sub-client resource returns, so it could never
  show. The README claim is removed with it.
- **Errors (API-ERRORS-01).** Error bodies are parsed in all three PanelDNS shapes: the `{ok,
  error}` envelope, Laravel validation `message` + `errors` (each field's first message), and a
  bare `message` (the "REST API switched off" 403, the IP-allowlist 403, 401). Field errors are
  also returned under `errors`.
- **Rate limits (RATE-429-01).** A 429's `Retry-After` is captured and reported ("PanelDNS rate
  limit reached (retry in N seconds)"); no further calls go to that server+token until it has
  passed, so the drift sync, Bulk Sync (which now stops early) and paging do not hammer a server
  that said slow down.
- **Fewer API calls per page (RATE-CALLS-01).** Org nameservers cached 5 min (the overview used to
  fetch them on every view), org summary 5 min, client overview summary + zone health 60 s
  together, admin-tab zone list cached with the summary, DNSSEC status 5 min (dropped on
  toggle/import), zone ownership memoised per request. The record update/delete no longer GETs
  the record first (PanelDNS scopes the record to the zone itself), and zone create no longer
  makes a quota pre-flight call that read fields the summary never returns — PanelDNS's own 422
  message is shown instead. An overview view is now 0–1 calls with warm caches (was 3–4); a
  record edit is 5 (was 7).
- **SEC-M14: transport errors redacted.** The raw cURL message (hostnames, IPs, TLS detail) is
  kept in the module log only; callers get "Could not connect to PanelDNS (network error N)".
  The licence `failureReason()` no longer echoes it into the admin banner either, while still
  showing PanelDNS's own refusal text for a 4xx — and the banner now shows that reason.
- **CreateAccount paths.** A WHMCS service password shorter than 12 characters (PanelDNS's
  minimum) made CreateAccount fail with 422; it is now omitted and the sub-client signs in by
  SSO. A stored sub-client id that no longer exists upstream (404) is re-provisioned instead of
  failing. Re-running Create on a linked service re-applies the product's limits.
- **Welcome email never sent when ticked (WELCOME-01).** WHMCS stores a ticked yesno option as
  `on`; the check compared against `yes`.
- **Records page after a change (REDIRECT-01).** After adding, editing or deleting a record, or
  toggling DNSSEC, the client was sent to the zone list (the zone id was only in the POST body);
  they now land back on that zone's records.
- The record manager's nameserver card now honours the product's NS1–NS4 overrides, like the
  overview and the welcome email.
- The embedded manager's own rate limit answers with a page, not a bare JSON body.
- `PanelDnsResellerLicenceCheck` gained the `class_exists()` guard the other shared classes got
  in 1.9.1.

### Security

- **SEC-M9 ported from paneldns-whmcs:** the welcome-mail exception log records the exception
  class only (the message can contain the client's email / service ID).
- Zone file content is logged by size only.

### Docs

- INSTALL.md lists the six scopes (adding the missing `records:read` / `records:write`) and a
  per-feature scope table, the plan rate limits, the rename upgrade steps with the SQL, and a
  note that tokens minted before PanelDNS 3.98.0 have no org binding and should be re-minted.
- README: typos ("pervice", "SSOtoken", the broken `CHACGENELOG.md` link), PHP badge 8.2+,
  directory structure and security sections; CLAUDE.md version table brought up to date;
  `build.php` default version 1.9.3.

### Tests

New: ZIP build + self-containment + load test; `getLegalVersion`; import field and 50 KB cap;
migration SQL builder and Capsule path; paging (`getAllPages`, ListAccounts, zone list);
grace-cron filter and success check; error-body parsing and 429 handling; the duplicate-email
policy; SSO `redirectTo`; `customvars` as an array; nested-secret and SSO-token log scrubbing;
yes/no option values. The tests now load the module through its shipped `lib/` layout. Run
locally on PHP 8.5.6 only (the release workflow runs them on 8.2; there is no PR CI).

---

## [1.9.2] — 2026-08-27

### Fixed

- **Past-due grace clock started one cycle late (GRACE-CLOCK-02).** This module already
  measured grace from `first_past_due_at` rather than from cache age, so it was never
  affected by the indefinite-grace bug the other billing modules had. But the `&& $cached`
  guard discarded the timestamp on the *first* past-due observation — when no cache exists
  yet — writing `null`. The next refresh a day later then set it to that later `now`, so the
  window ran **8 days instead of 7**. Simulated day 0→10 with a virtual clock: locked on day
  8 before, day 7 after.
- **`curl_close()` removed** (PHP8-CURL-01). No effect since PHP 8.0, deprecated in PHP 8.5,
  where it emitted a deprecation notice on every API call.

### Note on tags

Releases `1.8.0`, `1.9.0` and `1.9.1` were documented here but never tagged; the newest tag
was `v1.7.1`. Tagging resumes at `v1.9.2` — the three intervening versions remain untagged.

---

## [1.9.1] — 2026-06-16

### Fixed
- **Coexistence with the `paneldns-platform` WHMCS module.** The two modules bundled
  identically-named global classes (`PanelDnsApi`, `PanelDnsDriftSync`, `PanelDnsWelcomeMail`,
  `PanelDnsLicenceCheck`), so installing both on one WHMCS fataled with **"Cannot redeclare
  class"** (both `hooks.php` `require` them at global scope on every page). This module's
  classes are now prefixed **`PanelDnsReseller*`** so they can never collide with the platform
  module, and each shared class is wrapped in a `class_exists()` guard (belt-and-braces against
  the bundled `shared/` + `lib/` copies double-loading). The platform module is unchanged. You
  can now run both — platform to sell reseller accounts, this one to sell DNS to end users.
  (Version define synced from a stale 1.7.2 to the 1.9.x line.)

---

## [1.9.0] — 2026-06-07

### Added

- **Consent at sub-client provisioning (GDPR-LEGAL-02)**: `createAccount()` now passes optional `terms_acknowledged: true` and `terms_version` fields (fetched via `GET /api/v1/legal-version`) in the `POST /api/v1/sub-clients` payload when creating a new sub-client. WHMCS-provisioned sub-clients carry a `ConsentRecord` from day one, matching the platform module behaviour. Soft-fail: if the legal-version endpoint is unreachable, provisioning continues without the consent fields rather than blocking the order.
- **`PanelDnsApi::getLegalVersion()`** updated to call `GET /api/v1/legal-version` (now fully implemented in PanelDNS 3.48.0); returns the version string or empty string on soft-failure.
- **Re-consent banner (CONSENT-R-03)**: The client area overview shows an amber action-required banner when the sub-client's accepted terms version is behind the current platform version (`requires_consent: true` in the summary response). The banner links directly to the sub-client's authenticated portal session via `portal_sso_url` so the client can review and accept without navigating manually.

---

## [1.8.0] — 2026-06-07

### Added

- **Consent at provisioning (GDPR-LEGAL-01)**: `createAccount()` now fetches the current platform legal version via `GET /api/v1/legal-version` and passes `terms_acknowledged: true` and `terms_version` in the sub-client creation payload. WHMCS-provisioned sub-clients are GDPR-covered immediately at account creation, matching the platform module behaviour. Soft-fail: if the legal-version endpoint is unreachable, provisioning continues without the consent fields rather than blocking the order.
- **Re-consent banner (CONSENT-R-02)**: The client area overview now shows an amber action-required banner when the sub-client's accepted terms version is behind the current platform version (`requires_consent: true` in the summary response). The banner links directly to the sub-client's authenticated portal session (via `portal_sso_url`) so the client can review and accept without needing to navigate manually.
- **`PanelDnsApi::getLegalVersion()`**: New method calling `GET /api/v1/legal-version`, returning the version string or empty string on soft-failure. Added to `lib/PanelDnsApi.php` (and the `shared/PanelDnsApi.php` source of truth should be updated to match).

---

## [1.7.2] — 2026-06-06

### Security — OWASP hardening pass

- **H-7: SSRF pre-flight on server connections** — `PanelDnsResellerService::bulkSyncForServer()`, `DriftSync::reconcile()`, and `PanelDnsResellerHooks::apiForServer()` now resolve the configured server hostname with `gethostbyname()` and reject private/reserved IP ranges before making any connection.
- **H-8: Generic error in `resyncStatus()`** — returns `'Resync failed. See module log for details.'` instead of forwarding the raw API `error` field.
- **H-9: Ownership check before size cap in `importZone()`** — zone ownership is now verified before the 512 KB size limit is applied, preventing a size-cap oracle attack on unauthenticated zone IDs.
- **M-8: DriftSync exception messages** — `$e->getMessage()` replaced with `get_class($e)` in both catch blocks.
- **M-14: LicenceCheck generic error** — raw cURL error string removed from the licence-failure reason; replaced with a generic message.
- **DriftSync log sanitization** — API-sourced `$remoteStatus` and `$whmcsStatus` are HTML-escaped before interpolation into the `logActivity()` reason string.
- **hooks.php indentation fix** — `logActivity()` call in the DailyCronJob catch block was unindented (at column 0 inside an `if` block). Corrected.

---

## [1.7.1] — 2026-06-03

### Fixed

- **`shared/PanelDnsApi.php` synced from source of truth** (`paneldns-whmcs`) — comment labels normalised; `parse_url()` fallback in the HTTP warning now uses `'(unknown)'` instead of `$this->baseUrl` (which could expose port numbers in log output).

---

## [1.7.0] — 2026-06-03

### Added

- **DNSSEC card in embedded DNS manager (DNSSEC-01)** — the zone records page now shows a
  DNSSEC Signing card below the nameserver card. It displays the current enabled/disabled
  state, an Enable/Disable toggle button (POST `?a=do-dnssec-toggle`), and — when enabled —
  the DS records that the client must add at their domain registrar to complete the
  chain-of-trust. Algorithm is shown beneath the DS records. Silently hidden when the zone
  has no provider or the provider doesn't support DNSSEC. Requires PanelDNS v3.24+.
- New `doDnssecToggle()` and `fetchDnssecStatus()` methods in `EmbeddedDnsManager`.
- `'do-dnssec-toggle'` added to `ClientAreaAllowedFunctions`.
- `renderRecords()` now calls `GET /api/v1/zones/{zone}/dnssec` and passes `$dnssec` var to
  the template; non-fatal if endpoint returns non-2xx (template hides the card).

### Notes

- Registrar DS record submission is intentionally out of scope — too many registrar API
  variations. The WHMCS module shows the DS records for manual submission. Full registrar
  push remains available via the PanelDNS reseller dashboard.
- Requires `paneldns >= v3.24.0` for the new `/api/v1/zones/{zone}/dnssec` endpoints.

---

## [1.6.0] — 2026-06-03

### Added

- **BIND zone export in embedded DNS manager (EXPORT-01)** — a new "↓ Export (BIND)"
  button appears in the zone records page header. Clicking it calls
  `GET /api/v1/zones/{id}/export`, verifies zone ownership, and streams the BIND-format
  text file as a `{zone}.zone` attachment. Gracefully shows a flash error if the zone
  has no DNS provider configured. New `zone-export` action wired through
  `EmbeddedDnsManager`, `ClientAreaAllowedFunctions`, and `clientArea()`. Requires
  `PanelDnsApi::request()` to include `raw_body` in its return (non-JSON endpoint).
- **Client locale sync on `ClientEdit` (LOCALE-01)** — when a reseller's WHMCS client
  updates their profile, the module now includes a `locale` field in the
  `PATCH /api/v1/sub-clients/{id}` call mapped from `tblclients.language`. The
  PanelDNS portal renders in the client's WHMCS language automatically. Mapping: english→en,
  spanish→es, french→fr, german→de, portuguese/brazilian→pt, chinese/chinesesimp→zh\_Hans,
  chinesetrad→zh\_Hant. Unmapped languages are ignored. Requires PanelDNS v3.22+.
- **`PanelDnsApi`: `raw_body` in response array** — `request()` now always includes
  `raw_body` in its return. Existing callers are unaffected (they ignore unknown keys).
  Enables the export handler to read text/plain responses without a separate code path.

---

## [1.5.0] — 2026-06-03

### Added

- **`InvoicePaymentSuccess` hook — auto-unsuspend on payment (PAY-01)** — when a
  reseller's WHMCS client pays an overdue invoice, all their Suspended `paneldns-reseller`
  services are unsuspended in PanelDNS immediately (previously up to 24 hours after
  payment via the nightly DriftSync). The WHMCS service status is also mirrored back to
  Active. Implemented in `PanelDnsResellerHooks::onInvoicePaid()`, wired in `hooks.php`.
  Best-effort per service: one failure does not prevent other services being unsuspended.
- **Nameservers written to WHMCS service notes on provisioning (NS-NOTES-01)** — after a
  successful `CreateAccount`, the sub-client's org nameservers are written into the WHMCS
  service notes field. Support staff can see "point your domain here" values without
  logging into PanelDNS. Implemented in
  `PanelDnsResellerService::writeNameserversToServiceNotes()`.
- **Zone quota pre-flight check in embedded DNS manager (QUOTA-01)** — when a client
  tries to create a zone in the WHMCS-embedded manager, the module now calls
  `GET /api/v1/sub-clients/{id}/summary` first and shows a friendly "You've reached your
  zone limit (N/N) — please contact support to upgrade your plan" message if they are
  at capacity. Previously clients saw a generic API error.
- **Nameserver card on DNS records page (NS-CARD-01)** — the green "Your Nameservers"
  card previously shown only on the overview page is now also rendered at the bottom of
  the records management page (`zone-records.tpl`). Nameservers are cached 5 minutes
  per sub-client via `WHMCS\Cache\Store` so browsing between zones doesn't produce
  extra API calls. Implemented via `PanelDnsEmbeddedDnsManager::fetchNameservers()`.

---

## [1.4.1] — 2026-06-03

### Security — full OWASP re-audit (post-1.2.1 surface)

Second full security pass covering all code added since v1.2.1. All findings fixed.
These are new issues — the original v1.2.1 fixes remain in place.

**Critical**

- **`hooks.php` — fatal require path (C-1)** — `require_once __DIR__ . '/lib/DriftSync.php'`
  pointed at a non-existent path; the shared files live in `shared/` (loaded at build time
  into `lib/`, but the path was wrong). Changed to
  `require_once __DIR__ . '/../../../shared/DriftSync.php'` (matching the pattern used for
  `LicenceCheck.php` and `WelcomeMail.php`). Without this fix the `DailyCronJob` hook
  fatal-errored every night and DriftSync never ran.

**High**

- **`PanelDnsResellerService` constructor — SSRF pre-flight (H-2)** — hostname accepted
  without IP validation. Added `gethostbyname($host)` + `filter_var` with
  `FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE` before any connection is made.
- **`EmbeddedDnsManager` — zone name not validated (H-4)** — zone names forwarded to
  `POST /api/v1/zones` without format or length checks. Added
  `preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9_\-]|\.[a-zA-Z0-9])*$/', $name)` + 253-char limit
  + consecutive-dot check (`!str_contains($name, '..')`).
- **`templates/client/zone-records.tpl` — DOM XSS in JS confirm dialog (H-6)** —
  `{$r.type}` interpolated bare into a JS string literal. Replaced with
  `{$r.type|json_encode}` so any special chars are JSON-escaped before entering JS context.
- **`templates/client/zones-list.tpl` — DOM XSS in JS confirm dialog (H-7)** —
  `{$zone.name|escape}` inside a single-quoted JS string. Replaced with
  `{$zone.name|json_encode}`. `|escape` is HTML-entity encoding; it does not make a string
  safe inside a JS string literal.
- **`templates/client/sso-redirect.tpl` — open redirect via `javascript:` URI (H-8)** —
  `$redirect_url` rendered directly into `href`. Added Smarty scheme guard:
  `{if $redirect_url|substr:0:8 == 'https://'}…{else}#{/if}`.
- **`shared/DriftSync.php` — exception detail leakage (H-9)** — catch blocks passed
  `$e->getMessage()` to `logActivity()`. SQL fragments or internal paths could appear in
  the WHMCS activity log. Changed to `get_class($e) . ' (see module log)'`. Full detail
  still available via `logModuleCall()`.

**Medium**

- **`EmbeddedDnsManager::handle()` — no rate limiting (M-6/M-7)** — client AJAX
  endpoints could be hammered without restriction. Added sliding-window rate limit:
  60 req/min per sub-client via `\WHMCS\Cache\Store`. Cache failures are logged via
  `logModuleCall()` and fail open (logged, not silently bypassed).
- **`EmbeddedDnsManager` — CSRF token not rotated (M-5)** — the session CSRF token
  was never refreshed after a successful mutation. Added `rotateCsrf()` called at the
  end of every successful create/update/delete/import operation.
- **`templates/client/overview.tpl` — unescaped API output (M-2/M-21)** — usage counts
  and plan limits received from the PanelDNS API were output bare. All values now use
  `{|escape}`.
- **`shared/WelcomeMail.php` — PHP object injection via `serialize()` (M-10)** —
  welcome-email merge data packed with `serialize()`. Replaced with
  `base64_encode(json_encode($merge))`. Synced from `paneldns-whmcs/shared/`.
- **`shared/PanelDnsApi.php` — missing WHMCS file guard (M-19)** — no
  `if (!defined('WHMCS')) { die('Access denied.'); }` at the top. Guard added. Synced from
  `paneldns-whmcs/shared/`.
- **`shared/PanelDnsApi.php` — HTTP plaintext warning (M-12)** — Bearer tokens over
  `http://` now log a WARNING via `logModuleCall()`.
- **`EmbeddedDnsManager` — flash messages and API errors uncapped (M-15/M-17)** —
  flash message stored to session without length cap (reflected to browser). API error
  strings forwarded from provider without sanitisation. Flash capped at 512 chars;
  API error strings capped at 256 chars via `apiError()` helper.
- **`paneldns-reseller.php` — `ListAccountsProductField` missing from `MetaData()` (M-18)** —
  `ListAccountsProductField => 'configoption1'` added so WHMCS Sync knows which config
  option carries the plan identifier.
- **`lib/PanelDnsResellerHooks.php` — API error string in `logActivity()` uncapped (M-20)** —
  raw API error string (up to full response body) logged to WHMCS activity log.
  Capped at 200 chars with `substr()`.
- **`PanelDnsResellerService` — exception detail leakage (M-11)** — `testConnection()`
  and all catch blocks now log full detail via `logModuleCall()` and return generic
  user-facing strings only.

**Low**

- **`shared/LicenceCheck.php` — `STALE_HARD_LOCK` too long (H-1)** — stale cached
  licence trusted for 14 days on network failure. Reduced to 2 days. Grace clock now
  starts at `first_past_due_at` (stamped on first `past_due` fetch) so a brief network
  outage never advances the grace window.
- **`EmbeddedDnsManager` — TTL not lower-bounded (M-4)** — clients could submit TTL=0.
  TTL now enforced `max(60, (int)$ttl)`.
- **`PanelDnsResellerService` — grace days not clamped (L-4)** — `configoption10`
  grace-day value cast to int but not range-checked. Now `min(365, max(0, (int)$graceDays))`.

### Compatibility

No new `paneldns` platform API version required. Compatible with PanelDNS v3.5.x+.
Shared files (`PanelDnsApi.php`, `LicenceCheck.php`, `DriftSync.php`, `WelcomeMail.php`)
are in sync with `paneldns-whmcs v0.7.1`.

---

## [1.4.0] — 2026-05-30

### Fixed — Critical

- **Release ZIP was broken** — the GitHub Actions workflow was zipping raw source
  files without copying `shared/*.php` into `lib/`. Any install from a release tag
  would fatal immediately on `require_once __DIR__ . '/LicenceCheck.php'` because
  that file was never in `lib/`. A new `build.php` (mirroring the platform repo's
  approach) now copies all four shared files into `lib/` before zipping. The
  `lib/PanelDnsApi.php` test stub committed in v1.3.1 is removed from tracking and
  gitignored — `build.php` places the real file there at build time.

### Added

- **`build.php`** — copies `shared/*.php` into `lib/`, produces
  `dist/paneldns-reseller-whmcs-{VERSION}.zip`. Run locally with
  `php build.php` or `RELEASE_VERSION=1.4.0 php build.php`.
- **`SMOKE-TEST.md`** — 14-step post-install verification checklist covering
  connectivity, provisioning, welcome email, client area SSO, record CRUD,
  ListAccounts sync, suspend/terminate, and module log hygiene.
- **`workflow_dispatch`** trigger in GitHub Actions release workflow — enables
  manual re-builds without pushing a new tag.
- **`FORCE_JAVASCRIPT_ACTIONS_TO_NODE24`** env var in CI workflow — suppresses
  GitHub Actions Node.js deprecation warnings.
- **`.github/dependabot.yml`** — weekly Dependabot updates for Composer
  dependencies and GitHub Actions versions.

### Changed

- GitHub Actions `release.yml` updated to use `build.php` instead of raw `zip`
  command, ensuring shared files are present in every release ZIP.
- `.gitignore` updated: `lib/PanelDnsApi.php`, `lib/LicenceCheck.php`,
  `lib/DriftSync.php`, `lib/WelcomeMail.php` are now ignored (build artefacts).

---

## [1.3.1] — 2026-05-30

### Fixed

- **Client "Open full DNS Portal" button was broken** — the `?a=sso` action in the
  client area had no handler; clicking it silently re-rendered the overview page.
  Fixed with a dedicated `sso` branch in `clientArea()` that mints a 60-second SSO
  token and redirects via a new `sso-redirect.tpl` Smarty template with a JS guard
  that only navigates to `https://` URLs.
- **`openPortal` dead code removed** — `paneldns_reseller_openPortal()` and the
  corresponding `openPortal()` service method were unreachable since `AdminSingleSignOn()`
  replaced them in v1.3.0. Both removed.
- **`'usage'` removed from `ClientAreaAllowedFunctions`** — it was listed as an
  allowed client area action but had no handler. Removing it avoids WHMCS silently
  routing `?a=usage` requests to the default overview.

### Added

- **`ServiceSingleSignOn()` — client-facing SSO** — adds a "Login to PanelDNS" link
  button to the client's service page in the WHMCS client area (outside the module's
  own template). Mints a 60-second SSO token and redirects the client's browser to
  their authenticated portal session. Complements `AdminSingleSignOn()` (admin-side)
  added in v1.3.0.
- **`ServiceSingleSignOnLabel`** added to `MetaData()`.
- **`UsageUpdate()`** — WHMCS now populates its usage graphs for services on this
  module. Zone count maps to "Disk" and record count maps to "Bandwidth" — the
  standard pattern for DNS modules without actual disk/bandwidth metrics.
- **Welcome email template documented in INSTALL.md** — Step 5 now explains that
  `"PanelDNS Reseller Welcome"` must be manually created in WHMCS Email Templates
  before welcome emails will send. Without the template, provisioning succeeds silently
  and the client receives nothing. Includes the available merge fields and a note that
  the "Resend Welcome Email" admin button can be used as a manual fallback.
- **New test files** — 3 new PHPUnit test files covering security-sensitive pure logic:
  - `PanelDnsApiSecurityTest` — `isPrivateIp()` (all RFC ranges + edge cases) and
    `redactUrl()` (all sensitive param names, case insensitivity, multiple params)
  - `PanelDnsResellerHooksTest` — addon zone count regex (9 cases), grace period date
    comparison logic, grace marker regex parsing
  - `EmbeddedDnsManagerSecurityTest` — record type allowlist (13 allowed + 7 rejected),
    BIND import size cap arithmetic, CSRF token entropy, SSO redirect URL safety guard
  - Test count: 109 tests, 134 assertions (up from 63 tests before this release)
- **`decrypt()` stub added to test bootstrap** — allows `PanelDnsResellerHooks.php`
  to be loaded in the test environment without the WHMCS `decrypt()` function.

---

## [1.3.0] — 2026-05-30

### Added

- **`AdminSingleSignOn()` — proper portal redirect** — replaces the defunct "Open Portal
  as Client" custom button with WHMCS's native `AdminSingleSignOnLabel` / `AdminSingleSignOn()`
  mechanism. The admin now gets a dedicated "Login to PanelDNS as Client" link button in the
  service detail page that mints a 60-second SSO token and redirects their browser directly
  to the sub-client's authenticated portal session. The old custom button was broken — it
  minted the token but discarded the URL.
- **Nameserver card in client area** — the client overview page now permanently shows the
  reseller's configured nameservers (or the org defaults) in a green card. Clients always see
  "point your domains here" without needing to find the welcome email.
- **"Resend Welcome Email" admin button** — new per-service custom button in the WHMCS admin
  service detail page. Mints a fresh SSO token and re-sends the full welcome email. Useful
  when a client deletes or never receives their original welcome email, or for clients who
  were bulk-synced (who receive no welcome email automatically).
- **`ListAccounts()` implementation** — the WHMCS "List Accounts / Sync" tool on the server
  configuration page now works. Paginates through `/api/v1/sub-clients` (up to 5 000 accounts)
  and returns them in WHMCS format. WHMCS compares the returned `uniqueIdentifier` values
  against `tblhosting.dedicatedip` to surface orphaned or unprovisioned services.
- **Client profile sync** — `ClientEdit` WHMCS hook pushes name and email changes to the
  matching PanelDNS sub-client via `PATCH /api/v1/sub-clients/{id}`. Keeps both systems in
  sync when clients update their profile. No-ops silently if the client has no PanelDNS service.
- **WHMCS Configurable Options support** — `CreateAccount` and `ChangePackage` now check
  `$params['configoptions']['Zone Limit']` and `$params['configoptions']['Max Records Per Zone']`
  before falling back to product-level config options. Resellers can create WHMCS Configurable
  Options with those exact names to let customers choose their zone limit at checkout.
- **Zone list in admin service tab** — the admin service detail panel now shows the actual
  zone names (up to 20) alongside the usage counts. Full list visible via the portal.
- **Termination grace period** — new `configoption11` "Termination Grace Period (Days)"
  (default 0 = immediate delete). When set > 0, `TerminateAccount` suspends the sub-client
  instead of deleting it and stores a `[paneldns-grace:YYYY-MM-DD]` marker in the service
  notes. The nightly `DailyCronJob` hook checks for expired markers and hard-deletes the
  sub-client. Terminated services are already excluded from DriftSync so the suspension is
  never reversed before deletion.

### Changed

- `resolveNameservers()` private helper extracted from `sendWelcomeEmail()` — used by
  `sendWelcomeEmail()`, `resendWelcome()`, and the client area nameserver card. Single source
  of truth for NS resolution logic.
- `MetaData()`: `ListAccountsUniqueIdentifierField` corrected from `'serviceid'` to
  `'dedicatedip'` (sub-client IDs are stored there, not in serviceid).

---

## [1.2.1] — 2026-05-30

### Security

Full OWASP audit — all findings fixed:

- **[HIGH] DriftSync broken authentication** (`shared/DriftSync.php`) — `loadServerParams()`
  was returning the raw encrypted `accesshash` from `tblservers` without calling `decrypt()`.
  Every API call made by the daily drift sync silently failed authentication. Fixed to call
  `decrypt()` matching the pattern used in `PanelDnsResellerHooks::apiForServer()`.
- **[MEDIUM] XSS in flash message** (`EmbeddedDnsManager.php`) — user-supplied zone name
  was interpolated directly into the success flash message and stored in `$_SESSION`.
  Fixed with `htmlspecialchars()` before flash storage.
- **[MEDIUM] No record type allowlist** (`EmbeddedDnsManager.php`) — any string was
  accepted as a DNS record type and forwarded to the API. Added an allowlist of 13 standard
  types; invalid types throw `InvalidArgumentException` caught at both call sites.
- **[MEDIUM] Unbounded BIND import payload** (`EmbeddedDnsManager.php`) — no size limit on
  `$_POST['bind']` allowed memory-exhaustion DoS. Capped at 512 KB.
- **[LOW] PII in module logs** (`shared/PanelDnsApi.php`) — `search=email@example.com` query
  parameters appeared in the WHMCS module log. Added `redactUrl()` to strip `search`, `email`,
  `token`, `key`, `password`, and `secret` params before logging.
- **[LOW] Incomplete SSRF guard** (`shared/PanelDnsApi.php`) — `CURLOPT_IPRESOLVE_V4` was
  set but the resolved IP was not verified after the connection. Added post-connect private-IP
  check via `isPrivateIp()` covering RFC 1918, loopback, link-local, and RFC 6598 ranges.
- **[LOW] `@session_start()` error suppression** (`EmbeddedDnsManager.php`) — suppressed
  session misconfiguration errors that would silently disable CSRF protection. Replaced with
  `session_status() === PHP_SESSION_NONE` guard on all four call sites.
- **[LOW] Reactivation URL unescaped in error banner** (`shared/LicenceCheck.php`) — DB-sourced
  URL included verbatim in the licence error string. Fixed with `htmlspecialchars()`.
- **[LOW] SHA1 cache key** (`shared/PanelDnsApi.php`) — `identityHash()` used `sha1()`.
  Replaced with `hash('sha256', …)`.
- **[LOW] Exception messages in activity log** (`lib/PanelDnsResellerHooks.php`, `hooks.php`)
  — raw exception messages (potentially containing PII or SQL fragments) were passed to
  `logActivity()`. Replaced with `get_class($e)` only.

All four `shared/` files synced to `paneldns-whmcs` (source of truth) as required by the
ecosystem shared-file rule.

---

## [1.2.0] — 2026-05-30

### Added

- **Bulk sub-client sync** — a new "Bulk Sync Sub-clients" button on the WHMCS
  Server configuration page (`ServerCustomButtonArray`) iterates all Active and
  Suspended services on that server and ensures each has a matching PanelDNS
  sub-client. The sync is fully idempotent:
  - Services with a sub-client ID already stored in `dedicatedip` are skipped.
  - Services without an ID are looked up by exact email match against
    `GET /api/v1/sub-clients?search={email}`. If found the existing sub-client
    ID is linked (no duplicate created). If not found a new sub-client is
    provisioned.
  - Capped at 200 services per run to prevent PHP timeouts; re-run to continue
    on large installs.
  - Welcome emails are intentionally skipped during bulk sync (clients
    receive them on the next individual CreateAccount run or manually).
- **`PanelDnsApi::searchSubClients()`** — new typed helper wrapping
  `GET /api/v1/sub-clients?search=`. Synced to `paneldns-whmcs/shared/` as
  required by the shared-file sync rule.

---

## [1.1.0] — 2026-05-30

### Added

- **Domain lifecycle automation (DOMAIN-01/02)** — auto-create a DNS zone in
  PanelDNS when a domain is registered or transferred for the client, and
  optionally delete the zone when the domain is deleted. Both behaviours are
  per-product config options (`Auto-Create Zone on Domain Order`, default on;
  `Auto-Delete Zone on Domain Expiry`, default off). Hooks: `AfterRegistrarRegistration`,
  `AfterRegistrarTransfer`, `DomainDelete`.
- **Addon products (ADDON-01)** — selling a product addon named like
  "PanelDNS +10 Zones" raises the sub-client's zone limit by that many zones on
  activation and lowers it on suspension/termination. Hooks: `AddonActivated`,
  `AddonSuspended`, `AddonTerminated`. The extra-zone count is parsed from the
  addon name; falls back to 5 if no number is present.
- **Usage report in admin service detail** — the admin Services tab now shows
  live zones-used/limit and records utilisation with colour-coded progress bars,
  plus last-sync time and server hostname.
- **Zone health widget in client area** — the client overview surfaces any zones
  that are not in an active state so customers see problems at a glance.

### Notes

- Bulk WHMCS-client → sub-client sync was scoped but deferred: it cannot be made
  idempotent without an email-lookup endpoint on the PanelDNS API (repeat runs
  would create duplicate sub-clients), and provisioning DNS for every billing
  client is rarely desired. Will return once the API supports email dedup.

---

## [1.0.0] — 2026-05-30

Initial public release. Extracted from the paneldns-whmcs monorepo and published
as a standalone open-source module.

### Features

- Provision sub-client accounts in PanelDNS when WHMCS clients order
- Suspend / unsuspend / terminate lifecycle hooks
- Change package (update sub-client plan)
- Daily drift sync — keeps WHMCS and PanelDNS status in sync
- Welcome email with portal login link and SSO URL
- Embedded zone list and record management in WHMCS client area
- Licence verification against PanelDNS platform

---
