# Installation Guide — PanelDNS Reseller Module for WHMCS

This guide walks you through installing and configuring the PanelDNS Reseller module
so your WHMCS clients can order DNS hosting as a product.

---

## Before you start

You need:
- A **PanelDNS reseller account** — sign up at [paneldns.com](https://paneldns.com)
- **WHMCS 8.7+** with admin access
- **PHP 8.2+** on your WHMCS server
- The `curl` and `json` PHP extensions (standard on every modern WHMCS host)
- **Your own portal address**, e.g. `dns.yourbrand.com`, before you offer the product to customers: they
  see it when they open the DNS control panel ([Step 3](#use-your-own-portal-address--do-this-before-you-sell))

---

## Step 1 — Generate a PanelDNS API token

The module signs in to PanelDNS with an API token of your organisation. Never share it.

Create it while signed in as the **owner or an admin** of the organisation. If your
organisation reviews DNS changes before they go live, a change made with another member's
token waits for approval, and so does every change your customers make.

1. Log in to your PanelDNS reseller dashboard
2. Go to **Account → Integrations → API tokens** (**Settings → API Tokens** in older versions)
3. Click **New token** and give it a name, e.g. `WHMCS Module`
4. If **Access** offers **Billing module**, choose it, enter the public IP address of your WHMCS
   server in the IP allowlist, and pick the latest expiry date it allows. Such a token works
   for up to 365 days, and only from that address.
5. If there is no such choice, select these six scopes: `sub_clients:read`,
   `sub_clients:write`, `zones:read`, `zones:write`, `records:read`, `records:write`.
   Such a token works for **90 days**. Do not limit it to selected domains.
6. Click **Create** and copy the token. **It is shown only once.** Keep it in your password
   manager.

### Renew the token before it expires

When the token expires, everything the module does stops: new orders, suspensions and your
customers' DNS pages. Domains keep working.

1. Put the expiry date in your calendar, one week early. **Test Connection** and **Check
   Setup** also show how many days are left, on a PanelDNS that reports it, and warn from 14
   days before. PanelDNS emails the person who made the token 7 days and 1 day before.
2. Create a new token the same way.
3. Paste it into the server's **Access Hash** (Step 3), save, and click **Test Connection**.
4. Revoke the old token in PanelDNS.

Your customers' accounts and domains are not affected by a new token.

### Which feature needs which scope

A missing scope makes PanelDNS answer `403 Scope '…' required.` for that feature only.
Licence status, legal version, org summary, nameservers and the setup check need no scope.

| Feature | Scopes |
|---|---|
| Create / Suspend / Unsuspend / Change Package | `sub_clients:write` |
| Terminate (and the grace-period delete); PanelDNS deletes the zones itself (since 1.9.7) | `sub_clients:write` |
| Create when the client's email already has a sub-client (duplicate-email check) | `sub_clients:read` |
| "Open DNS control panel" (customer, and staff on the service) | `sub_clients:write` |
| Admin service tab, Resync Status, usage update (off by default), WHMCS Sync (ListAccounts), daily drift sync | `sub_clients:read` (+ `zones:read` for the zone names on the admin tab) |
| Bulk Sync | `sub_clients:read` + `sub_clients:write` |
| Addon products (extra zones) | `sub_clients:read` + `sub_clients:write` |
| Client profile (name) sync | `sub_clients:write` |
| Client area: zone list, zone health, BIND export, DNSSEC status | `zones:read` |
| Client area: add / delete zone, BIND import, DNSSEC on/off | `zones:write` |
| Client area: record list | `records:read` |
| Client area: add / edit / delete records, copy a domain's records, email setup | `records:read` + `records:write` |
| Client area: change history, certificate dates and DNS lookups of a domain | `records:read`, `zones:read` |
| Client area: undo a change | `records:write` |
| Client area: web redirects | `zones:read` + `zones:write` |
| A second service for the same client | `sub_clients:read` + `sub_clients:write` |
| Staff view of domains and records; usage metrics for Usage Billing | `zones:read` + `records:read`; `sub_clients:read` |
| Client area: change the nameservers of a domain | `zones:read` + `records:read`; the change itself is made by WHMCS |
| Auto-create zone on order, domain registration or transfer | `zones:write` (+ `records:write` for **Records for New Domains**) |
| Auto-delete zone on domain deletion | `zones:read` + `zones:write` |

> **Tokens created before PanelDNS 3.98.0** carry no organisation binding: PanelDNS
> resolves them to the token owner's *first* organisation. If your PanelDNS login
> belongs to more than one organisation, create a fresh token from inside the
> organisation this WHMCS sells for, and paste it into the server's Access Hash.

### Rate limits

PanelDNS limits API calls per organisation by plan — **Starter 60, Pro 300, Agency
1,200 requests per minute** — shared by every token of the org, and separately 60
*failed* authentications per minute per IP. When a limit is hit the module shows
"PanelDNS rate limit reached (retry in N seconds)" and makes no further calls to that
server until the `Retry-After` time has passed. A client-area page costs 0–2 calls with
the module's caches warm, and a few more the first time a domain is opened; the Sync tool (ListAccounts) costs one call per 50 sub-clients.

---

## Step 2 — Download and install the module files

1. Go to the [Releases page](https://github.com/hostingsimple/paneldns-reseller-whmcs/releases)
2. Download the latest `paneldns-reseller-whmcs-X.X.X.zip`
3. Extract the ZIP — it contains a `modules/` folder
4. Copy the `modules/` folder into your WHMCS root directory

The final path should be:

```
<whmcs-root>/
└── modules/
    └── servers/
        └── paneldnsreseller/
            ├── paneldnsreseller.php
            ├── hooks.php
            ├── templates/client/       (*.tpl, dns.css, dns.js)
            ├── lang/                   (english.php and six more)
            └── lib/
                ├── PanelDnsResellerService.php
                ├── PanelDnsResellerHooks.php
                ├── PanelDnsResellerMigration.php
                ├── PanelDnsResellerModule.php
                ├── PanelDnsResellerLang.php
                ├── PanelDnsResellerText.php
                ├── PanelDnsResellerRecord.php
                ├── PanelDnsResellerLookup.php
                ├── PanelDnsResellerEmailSetup.php
                ├── PanelDnsResellerSetupPages.php
                ├── PanelDnsResellerZonePages.php
                ├── PanelDnsResellerStaffCard.php
                ├── PanelDnsResellerStaffView.php
                ├── staff.css
                ├── PanelDnsResellerMetrics.php
                ├── EmbeddedDnsManager.php
                ├── PanelDnsApi.php
                ├── LicenceCheck.php
                ├── DriftSync.php
                └── WelcomeMail.php
```

No Composer install and no tables of its own — the module folder is self-contained.
(Upgrading from 1.9.2 or earlier? See [Upgrading](#upgrading) — the folder name changed.)

---

## Step 3 — Add a server in WHMCS

The "server" in WHMCS represents your connection to the PanelDNS API.

1. In WHMCS Admin, go to **Setup → Products/Services → Servers**
2. Click **Add New Server**
3. Fill in:

   | Field | What to enter |
   |---|---|
   | **Name** | Anything descriptive, e.g. `PanelDNS` |
   | **Hostname** | Your own portal address, e.g. `dns.yourbrand.com` — see below |
   | **Secure** | ☑ Tick this (uses HTTPS) |
   | **Username** | Leave blank |
   | **Password** | Leave blank |
   | **Access Hash** | Paste your API token from Step 1 |
   | **Module** | Select **PanelDNS (Reseller — Sub-client DNS Hosting)** (module `paneldnsreseller`) |

4. Click **Save Changes**
5. Click **Test Connection**. It fails, and says why, for anything the module cannot work
   with: an unreadable or refused token, a token limited to selected domains, or one without
   the two `sub_clients` scopes. If it connects but something else needs attention, it says
   so: another missing scope, a token that expires soon, no default DNS server, or no welcome
   email template. If your WHMCS version shows only the result and not the text, use the
   **Check Setup** button on a service, or the Activity Log. See also
   [Troubleshooting](#troubleshooting).

### Use your own portal address — do this before you sell

> **Your customers see this address.** "Open DNS control panel" is the main button on their service
> page (since 1.11.0) and signs them in to PanelDNS. Their browser then shows the address of that page.
> Set up your own address before you offer the product to customers.

1. In PanelDNS, open **Settings → Branding** and set up your own portal address, e.g.
   `dns.yourbrand.com`. Wait until it is verified and active
   ([White-labelling](https://devdocs.paneldns.com/portal/white-labelling)). Before that, HTTPS
   does not work on it.
2. Enter it as the **Hostname** of the server in WHMCS.
3. As a test client, click **Open DNS control panel** and look at the address in the browser: it is
   yours.

Customers then see only your brand. A recent PanelDNS uses your verified portal address for
the sign-in link even when the hostname here is another one. An older PanelDNS uses the
hostname you enter here.

**Without your own address,** enter the one PanelDNS gave you, e.g. `app.paneldns.com`. Everything
works, but customers who open the DNS control panel may see that address.

### Set a default DNS server in PanelDNS

New domains go on your organisation's **default DNS server**. Without one, a new domain is
saved but does not work, and the customer reads that it is not live yet. Before you sell, choose
it in PanelDNS under **DNS → DNS servers → Default DNS server** (as an owner or admin). If your
PanelDNS does not have that setting yet, use **DNS Server ID** (Step 4) on the product.

To put the domains of one product on another server, enter that server's number in the product's
**DNS Server ID**. The number is in the address of the server's edit page in PanelDNS.

---

## Step 4 — Create a product

1. Go to **Setup → Products/Services → Products/Services**
2. Click **Create a New Product**
3. Set the product type to **Other** and choose a product group. For the type *Hosting
   Account*, WHMCS themes can show a server name, IP address and username on the customer's
   service page, which mean nothing for DNS and may show the PanelDNS address.
4. On the **Module Settings** tab:
   - **Module Name**: **PanelDNS (Reseller — Sub-client DNS Hosting)** (`paneldnsreseller`)
   - **Server Group**: select the server group containing your PanelDNS server

   Saving the product with this module also makes WHMCS register the module's
   `hooks.php` (daily drift sync, grace-period cron, domain, addon and client-edit hooks) —
   WHMCS only loads a provisioning module's hooks once a product using it is saved.

5. Still on Module Settings, configure the options:

   > Five settings have new names since 1.10.1, and their values stay: **Domain Limit** was Zone
   > Limit, **Max Records Per Domain** was Max Records Per Zone, **Add New Domains
   > Automatically** was Auto-Create Zone on Domain Order, **Remove Expired Domains
   > Automatically** was Auto-Delete Zone on Domain Expiry, and **Allow Domains Not in This
   > Account** was Allow Zones for Domains Not in This Account.

   | Option | Recommended setting | Notes |
   |---|---|---|
   | Domain Limit | `5` | How many domains this plan allows |
   | Max Records Per Domain | `100` | How many records each domain can have |
   | Send Welcome Email | `Yes` | Emails the customer a link to their service and their nameservers. Needs the template of Step 5. Leave WHMCS's own **Welcome Email** (Details tab) at *None*, or the customer gets two emails |
   | NS1–NS4 Hostname | *(leave blank)* | Only needed for white-label nameservers |
   | SOA Email | *(leave blank)* | Only needed if you want a custom SOA contact email |
   | Add New Domains Automatically | `Yes` | Recommended — domains are added automatically when clients register them, or a transfer completes |
   | Remove Expired Domains Automatically | `No` | Leave off unless you are sure clients don't need the data |
   | Allow Domains Not in This Account | `No` | Off: clients can add zones only for domains Active on their own WHMCS account. Turn on only if they host domains registered elsewhere (see below) |
   | Termination Grace Period (Days) | `0` | Days to keep a terminated customer's account and domains before they are deleted. 0 deletes at once |
   | Report Counts as Disk/Bandwidth Usage | `No` | Leave off unless you want zone and record counts in WHMCS's disk and bandwidth usage fields, which WHMCS labels MB. Skipped while Overages Billing is on for the product |
   | DNS Server ID | *(leave blank)* | Since 1.10.0. Blank uses your organisation's default DNS server |
   | Records for New Domains | *(your choice)* | Since 1.10.0. Records added to every new domain (see below) |

   **Records for New Domains** (since 1.10.0). One record per line: name, type, value. `@` is
   the domain itself, also as the value of a CNAME, MX, NS or SRV record. MX and SRV need a
   priority first. For example, for customers whose website and email you host:

   ```
   @    A      203.0.113.10
   www  CNAME  @
   @    MX     10 mail.@
   @    TXT    v=spf1 mx -all
   ```

   Types: A, AAAA, CNAME, MX, TXT, NS, SRV, CAA; at most 20 lines. The records are added once,
   when the domain is added. A record that cannot be added does not stop the rest; the
   Activity Log says which one and why. Changing this setting does not change existing domains.

   **Allow Domains Not in This Account** (since 1.9.5). All your customers
   share your nameservers, which answer from the most specific zone they hold. A zone for
   a name the customer does not own therefore takes over that name's DNS once the name
   points at your nameservers. With the option **off**, **Add Zone** accepts only a domain
   that is **Active** under **Domains** on the customer's own WHMCS account. The product's
   Domain field does not count, because the customer types it at order time. With the
   option **on**, any name is accepted except one that equals, contains or sits inside a
   zone of another sub-client or of your own org. Turn it on for DNS-only plans whose
   customers bring domains registered elsewhere.

6. Set your pricing on the **Pricing** tab as normal
7. Click **Save Changes**

### Optional: let customers choose their zone limit at checkout

The module reads WHMCS Configurable Options before falling back to the product-level
Domain Limit. To offer a "choose your plan size" dropdown at order time:

1. **Setup → Products/Services → Configurable Options → Create a New Group**
2. Add an option named exactly **`Domain Limit`** (and optionally
   **`Max Records Per Domain`**). The names before 1.10.1, `Zone Limit` and
   `Max Records Per Zone`, still work
3. Add the values customers can pick — e.g. `5`, `10`, `25`
4. Link the option group to your product on its **Configurable Options** tab

The customer's selection takes precedence; if no Configurable Option is set, the
product's Module Settings value is used.

**To sell "no limit"** (since 1.10.0), add the value `unlimited` to a dropdown or radio option, or
`unlimited|No limit` to show your own words. The customer can then use as much as your PanelDNS plan
allows, and zone-pack addons change nothing.

Only that word removes the limit. 0, a blank, a negative number or other text gives the limit of
the product. An option of the type **Quantity** starts at 0, so a customer who leaves it there gets
the product's limit.

This is distinct from **addon products**
(Step 9), which *add* extra domains to an existing limit after provisioning — use
Configurable Options for the base plan size, addons for upgrades.

---

## Step 5 — Create the welcome email template

The module sends this email when an account is created. Without the template no email is sent;
the order still goes through, and the Activity Log says that the email was not sent.

1. Go to **Setup → Email Templates → Create New Email Template**
2. Set:
   - **Email Type:** Product/Service
   - **Unique Name:** `PanelDNS Reseller Welcome` *(exactly this; customers do not see it)*
   - **Subject:** `Your DNS is ready`
3. Switch the editor to its HTML source view and paste this text:

   ```html
   <p>Hello {$client_name},</p>
   <p>Your DNS service is ready. Here you decide where your website and email point.</p>
   <p><a href="{$dns_manage_url}">Manage your DNS</a><br>
   Sign in with the account you already use with us.</p>
   {if $dns_nameservers}
   <p><strong>One step left:</strong> set these nameservers for your domain, at the company where you bought it.</p>
   <pre>{$dns_nameservers}</pre>
   <p>If you bought the domain from us, you find this under Domains, then Nameservers. A change can take up to a day to reach everyone. If your website or email already works, add its records first.</p>
   {/if}
   <p>Need help? Just reply to this email.</p>
   <p>{$signature}</p>
   ```

4. Save the template, then click **Check Setup** on a service: it says so if the template is
   still missing.

| Merge field | What it contains |
|---|---|
| `{$dns_manage_url}` | The customer's service page in your WHMCS. It never expires; they sign in to WHMCS as usual |
| `{$dns_nameservers}` | The nameservers for their domains, one per line |
| `{$dns_portal_url}` | The address of the PanelDNS portal, where they can sign in with a password of their own. Empty for a second service of the same client, which has no password |
| `{$dns_soa_email}` | The SOA contact |

**Templates made for 1.9.9 or earlier** keep working. `{$paneldns_login_url}` was a sign-in link
that stopped working after 60 seconds; it is now the service page, so remove any "valid for 60
seconds" from your text. `{$paneldns_portal_url}` and `{$paneldns_nameservers}` still exist.

**Resend Welcome Email** on a service sends it again, and says why when it cannot.

---

## Step 6 — Test with a real order

Place a test order:

1. Create or use a test client account in WHMCS
2. Order the product you just created
3. In WHMCS Admin, navigate to the order and **Accept** it
4. The service should move to **Active** status

Verify it worked:

- In WHMCS Admin → **Clients → [your test client] → Services**, find the service
  and click **View Details**
- The service should show a **PanelDNS Sub-client ID**
- Click **Check Setup** — it should report success, or say what to look at
- In your PanelDNS dashboard → **Sub-clients**, the new account should appear
- Click **Open DNS control panel** on the service — you should land in PanelDNS signed in as
  the customer
- In the list of servers, the sign-in button **Open PanelDNS** opens your own dashboard
- The test client's service page should show **Open DNS control panel** as the main button and
  **Quick edit** beside it. The address in the browser after the first one should be your own
- If the order had a domain that is Active on the client's account, that domain is already there
- Add a domain and check that it is not marked "Not live yet"

---

## Step 7 — (Optional) Bulk sync existing WHMCS clients

If you already have WHMCS clients who should have PanelDNS accounts but were
provisioned before this module was installed, use the bulk sync to catch them up.

1. Open **any service** that uses this PanelDNS server in WHMCS Admin
2. Under **Module Commands**, click **Bulk Sync (all services on this server)**

It covers every service on that server, not only the one you opened. You need the admin
permission **Perform Server Operations** (Setup → Administrator Roles). WHMCS has no
server-level button for a module like this one, so up to 1.9.9 the button described here never
appeared.

The sync will:
- **Skip** services that already have a sub-client ID (already provisioned — safe to
  re-run at any time)
- **Report, never link,** services whose client email exactly matches an existing
  PanelDNS sub-client. WHMCS does not verify client email addresses, so a matching email
  does not prove the client owns that sub-client — linking it would let them sign in as
  its real owner. These are listed under **Needs review** with the service and
  sub-client ids. To link one, first confirm the sub-client belongs to that client, then
  enter the sub-client ID in the service's **Dedicated IP** field and run **Create**.
- **Create** sub-clients for services with no match in PanelDNS, with the limits of the
  product, the options chosen at the order and the active zone-pack addons
- **Stop early** if PanelDNS rate-limits the run — click the button again a minute later

The result is shown immediately, and written to the Activity Log, e.g.:
```
Created: 12 | Needs review (not linked): 1 | Skipped (already provisioned): 47 | Review: service #812: sub-client #77 has this client's email. These were NOT linked …
```

> **Upgrading from 1.9.3 or earlier:** older versions of Bulk Sync linked email matches
> automatically. Check any service it reported as **Linked**: the admin service tab shows
> the sub-client email — clear Dedicated IP on any service whose sub-client is not that
> client's.

> **Note:** Welcome emails are not sent during bulk sync. If you want clients to
> receive login details, send them manually or trigger a re-send from each service.

> **Large installs:** The sync is capped at 200 services per run to prevent PHP
> timeouts. If you see "Cap reached — re-run to continue", click the button again.

---

## Step 8 — (Optional) White-label nameservers

If you want clients to see your own nameservers (e.g. `ns1.yourbrand.com`) instead
of the PanelDNS defaults:

1. Set up vanity nameservers in your PanelDNS dashboard → **Settings → Nameservers**
2. In WHMCS, edit your product's **Module Settings**
3. Fill in **NS1–NS4 Hostname** with your vanity nameserver hostnames
4. These are shown in the welcome email and in the client area "use these
   nameservers" panel

The sub-client inherits your org's actual nameservers server-side — these fields
only control the display. See the
[Reseller handbook](https://devdocs.paneldns.com/handbooks/reseller), section *Vanity
nameservers*, for the setup and the glue records at your registrar.

---

## Step 9 — (Optional) Addon products for extra zones

> **Since 1.10.0 every addon whose name ends in `+N Zones` or `+N Domains` adds domains**, whatever
> comes before it. **Before you upgrade**, rename any addon for something else that ends that way.

You can sell zone-limit upgrades as WHMCS product addons:

1. In WHMCS Admin, go to **Setup → Products/Services → Product Addons**
2. Create a new addon whose name ends in **`+N Zones`** or **`+N Domains`**, where N is the
   number of extra domains. Customers see the name, so use your own brand:
   - `Acme DNS +10 Domains`
   - `+1 Domain`
   - `PanelDNS +10 Zones` (the only form up to 1.9.9; it still works)

   Letter case and spacing do not matter. Any other name, such as `Extra 25 Zones` or `DNS
   Zone Pack (+5)`, is **not** a zone pack and changes nothing.
3. Link the addon to your PanelDNS product(s)

The sub-client's zone limit is always the product's Domain Limit (or the customer's "Zone
Limit" Configurable Option) plus the zones of every **active** zone-pack addon on the
service. The module sets it again whenever an addon is activated, unsuspended, suspended,
terminated or cancelled, and on every package change, by running the module's Change
Package through WHMCS. Repeating an event, or events arriving in a different order, gives
the same limit. A product Domain Limit of 0 (inherit the org plan) stays 0.

Before 1.9.6 every addon on the service counted, with 5 zones when its name had no number,
and the limit was adjusted rather than recomputed. Rename older zone-pack addons to the
pattern above when upgrading.

---

## Step 10 — (Optional) Automatic zone creation

When a DNS service is ordered with a domain that is already **Active** on the client's account,
that domain is added as soon as the service is created (since 1.10.0).

When a client registers a domain later through WHMCS (via any registrar module), or a domain
transfer to you completes, this module can automatically create a matching DNS zone in
PanelDNS. The zone goes to the sub-client of that client's active service of this module.

This feature is enabled by default via the **Add New Domains Automatically**
product config option. No additional setup is required. The module registers two WHMCS
hooks:

- `AfterRegistrarRegistration`, which runs after a successful register command;
- `DomainTransferCompleted`, which runs when WHMCS's domain sync cron marks a transfer
  completed. Transfers therefore get their zone after the next domain sync that sees the
  transfer complete, not when the transfer is ordered.

Before 1.9.5 the module used `AfterRegistrarTransfer`. WHMCS runs that hook when the
transfer is submitted, whether or not it succeeds, so ordering a transfer of someone
else's domain created its zone. Both hooks now also check that the domain is on that
client's account (and not Cancelled, Fraud, Transferred Away or Expired). Otherwise they
skip it and write an Activity Log entry.

To also auto-delete zones when domains expire, set **Remove Expired Domains
Automatically** to `Yes` on the product. This is off by default because zone data may
still be useful to clients even after a domain expires.

---

## What customers can do themselves

On the service page, customers have two buttons, and the service's menu has the same two in the
same order. Each domain's own page in WHMCS has them too.

| Button | Opens |
|---|---|
| **Open DNS control panel** | Your PanelDNS portal, signed in. From a domain's page, at that domain |
| **Quick edit** | The DNS pages inside WHMCS, described below |

If the control panel cannot be opened, the message offers Quick edit. A domain that is not in the
DNS service yet can be added from either button.

Since 1.10.0 the DNS pages guide a customer who brings a domain that is already in use. You do not
have to set anything up.

1. **Copy the records.** The module asks DNS for about 40 common names of the domain and shows what
   it finds. The customer ticks what to add, at most 20 records at a
   time. DNS cannot list every record, and the page says so: records with unusual names are missing.
   Your WHMCS server does the lookup with its own DNS resolver, so the PHP function `dns_get_record` must be allowed there.
2. **Set up email** for Google Workspace or Microsoft 365, with a preview.
3. **Change the nameservers.** For a domain that is Active under **Domains** on the customer's own
   account, one button changes them through the registrar module of the domain. **Allow Domains
   Not in This Account** does not extend this to other names. The page shows by hand what
   to enter when the domain was bought elsewhere, when it is not live on a DNS server yet, or when
   WHMCS cannot read its current nameservers.

**Who may change nameservers.** The account owner, and users of the account who may manage domains
(WHMCS calls this permission `managedomains`) as well as **Perform Single Sign-On**. If WHMCS cannot
say what a user may do, the answer is no. Every change is in the Activity Log with the old and new
nameservers.

**DNSSEC.** A domain that is still signed at the old DNS company stops working when its nameservers
change. The module cannot see that, so the page explains it and asks the customer to confirm.

**Notes on records** are the comments of the record in PanelDNS. Customers can read and change
them here and in the PanelDNS portal, so do not write anything there that is only for your team.

---

### More about one domain

These need a PanelDNS that offers them, and some need a plan that includes them. Where that is
not so, the customer does not see them.

- **Change history** lists what changed in the last 90 days, by the customer ("you"), your team or
  automatically. **Undo** puts a record back as it was, as long as it has not changed since. When
  your organisation reviews changes, an undo waits for approval too.
- **Web redirects** send visitors of a name on to another address. Saving one replaces the A,
  AAAA and CNAME records of that name, and the page says so. If your organisation reviews changes,
  customers cannot change redirects here. When something about a redirect needs attention, the
  Activity Log says what.
- **Certificate and lookups.** The records page shows until when the website's certificate is valid,
  and how many DNS lookups the domain had in the last 24 hours.
- **Open in DNS control panel**, at the top of each page, opens the portal at that domain.

### Languages

Customers read the pages in the language of their WHMCS account. The texts are in
`modules/servers/paneldnsreseller/lang/`, in files named like WHMCS's own: `english.php`,
`spanish.php`, `french.php`, `german.php`, `portuguese-pt.php` (also used for `portuguese-br`),
`chinese-cn.php` (Simplified) and `chinese.php` (Traditional). Any other language, and any text
missing in a file, shows English.

All files but `english.php` are **machine translated**. Have someone who speaks the language read
them if many of your customers use it. You may change a text or add a language; keep every
`:word`, which the module fills in. An update replaces these files, so keep a copy of your
changes. Pages and messages for staff are in English, and the welcome email is in the language
you write it in.

---

## Usage Billing (optional)

WHMCS can count the domains and DNS records of each service and charge for them. The module only
reports the numbers. **Nothing is charged until you set a price.**

1. Open the product, tab **Module Settings**. The metrics **DNS Domains** and **DNS Records** are
   listed there
2. Switch on the ones you want and set their prices. WHMCS's page on
   [Usage Billing](https://docs.whmcs.com/9-1/products/configuration-options/usage-billing/) says
   how, and when they are invoiced. A metric without a price should only be counted;
   check that in step 3 before you use it for customers
3. Try it with a test client first. On the service, **Metric Statistics** shows the numbers and
   **Refresh Now** reads them again; compare them with PanelDNS

The WHMCS cron reads the numbers twice a day. At most 150 services per server are read in one run, 50 a minute;
the next runs do the rest. A number that could not be read is left out, never reported as 0.
WHMCS finds a service by its **Username**, which this module sets to the sub-client ID (the daily sync does
it for older services). A service without a Username, or with the same one as another service of this module
on the same server, is not reported.

This is not the option **Report Counts as Disk/Bandwidth Usage**, which fills older WHMCS fields.

---

## Daily drift sync

The module registers a WHMCS cron hook that runs nightly. It compares the WHMCS service
status with the PanelDNS sub-client status. **WHMCS is the source of truth** (since
1.9.6), so a difference is only ever settled towards the more restrictive state:

| WHMCS | PanelDNS | What the sync does |
|---|---|---|
| Active | suspended | sets the service **Suspended** in WHMCS and adds `[paneldns-drift:suspended-by-sync]` to its admin notes |
| Suspended, with that marker | active again | writes "drift reported, not applied" to the Activity Log; nothing is changed. The suspension came from PanelDNS, so check the service and unsuspend it in WHMCS yourself |
| Active or Suspended | cancelled | sets the service **Terminated** in WHMCS |
| Suspended | active | **suspends the sub-client again** in PanelDNS; WHMCS is not changed |
| Pending, Completed (or another status) | active, suspended or cancelled | writes "drift reported, not applied" to the Activity Log for you to review; nothing is changed |
| any | not found (404) | writes an Activity Log line and adds `[paneldns-drift:not-found]` to the service's admin notes; the status is not changed |

The marker goes away when you suspend, unsuspend, change or terminate the service in WHMCS.

One run checks up to 100 services. The next night continues after the last one checked, so
every service gets its turn (since 1.10.0; before, a larger installation had the same services
checked every night). The sync never sets a service Active. A PanelDNS rate limit stops the run,
and the next night starts with the service it stopped at. A service whose **Dedicated IP** holds anything but the sub-client id (an IP
address, say) is skipped. The policy is the same as the operator module's
(paneldns-whmcs 1.1.4), except that a "not found" never terminates a service here.

If three or more lookups on one server come back "not found" and they are most of that
server's lookups, or PanelDNS refuses the token (HTTP 401/403), the sync assumes the
server's API token is wrong (for example a token of another PanelDNS organisation). It
changes and flags nothing on that server, stops for the night, and writes one Activity Log
line naming the server.

Before 1.9.6 the sync copied the PanelDNS status into WHMCS: a WHMCS suspension was lifted
the night after the sub-client was re-activated in PanelDNS, and every "not found" set the
service Terminated.

It covers this module's services only; the operator module (`paneldnsplatform`)
reconciles its own. No setup is required beyond the standard WHMCS
cron — but WHMCS only loads the module's hooks after a product using the module has
been saved once (Step 4).

## Suspension and payment

**Suspending a service does not take its domains offline.** The customer can no longer change
their DNS, in WHMCS or in PanelDNS, but their domains keep answering, so their website and email
keep working. The same goes for the termination grace period. To stop a domain, suspend the zone
in PanelDNS.

The module adds no invoice hook. Suspending and unsuspending for non-payment is WHMCS's
own automation (**Setup → Automation Settings**), which calls the module's Suspend and
Unsuspend:

- **Enable Suspension** suspends an overdue service with the reason "Overdue on Payment",
  and the module suspends the sub-client in PanelDNS.
- **Enable Unsuspension** unsuspends that service when its overdue invoice is paid, and
  the module re-activates the sub-client. Paying some other invoice, such as an Add Funds
  invoice, does not.
- WHMCS does not unsuspend a service you suspended by hand with your own reason (for
  example "Abuse"), whatever the client pays. Unsuspend it yourself when you are ready.

Up to 1.9.4 the module registered an `InvoicePaymentSuccess` hook that re-activated every
suspended service of a client on any payment, whatever the reason for the suspension.
WHMCS has no hook of that name, so it should never have run. It was removed in 1.9.5.

## Client profile sync

When a client edits their profile, the new **name** is pushed to their PanelDNS
sub-client. The email address is not: PanelDNS keeps a sub-client's email fixed (it
is the sub-client's sign-in identity), and its API does not accept email or language
changes.

---

## Module logs

All API calls are recorded in WHMCS with API keys redacted:

**WHMCS Admin → System Logs → Module Log**

Filter by module name `paneldns` (API calls) or `paneldnsreseller` (module errors) to
see only PanelDNS entries. Each API entry shows the HTTP method, endpoint, response
status, and any error message. Connection errors are logged here in full; WHMCS
screens and the client area only ever show a generic "could not connect" line.

---

## Upgrading

### From 1.9.3 onwards

1. Download the new ZIP from the [Releases page](https://github.com/hostingsimple/paneldns-reseller-whmcs/releases)
2. Extract it over your WHMCS root, overwriting `modules/servers/paneldnsreseller/`
3. No database changes or WHMCS cache clearing needed
4. **1.9.5:** clients can now add zones only for domains on their own WHMCS account. On
   products whose customers host domains registered elsewhere, tick **Allow Domains
   Not in This Account** (Step 4).
5. **1.9.6:**
   - Only addons named `PanelDNS +N Zones` add zones. Rename other zone-pack addons
     (Step 9). Existing limits change on the next addon or package change of each service.
   - Users of a client account (not the owner) need the **Perform Single Sign-On**
     permission to use the DNS manager and the portal button in the client area. Owners
     grant it under **Account → User Management**.
   - After the first nightly run, look for `[paneldns-drift:not-found]` in service notes
     and `drift sync` lines in the Activity Log (see Daily drift sync). Before 1.9.6 those
     services would have been terminated.
6. **1.9.7:** Terminate makes one call, `DELETE /api/v1/sub-clients/{id}`, and PanelDNS
   deletes the zones. Run **PanelDNS 3.106.1 or later**: an older server deletes only the
   sub-client and leaves its zones live as org-level zones (the Activity Log line after a
   Terminate then says the server did not report deleting them). The nameserver lists use
   PanelDNS 3.152.0's `effective` nameservers; on an older server they show the org's
   configured ones, as before.
7. **1.9.8:** the nameservers in a service's notes move into a
   `[paneldns-nameservers]` … `[/paneldns-nameservers]` block the next time Create runs for
   it; the rest of the notes is kept (earlier versions replaced the whole field). Zone
   imports are capped at 51,200 characters rather than 51,200 bytes.

8. **1.10.0:**
   - Click **Test Connection** once, and **Check Setup** on a service. They now say what needs
     attention, such as a missing default DNS server or a token that expires soon.
   - Replace the welcome email with the text of Step 5, and change the product type to
     **Other** if it is *Hosting Account* (Step 4).
   - **Before you upgrade, check the names of your product addons (Step 9). Every addon whose
     name ends in `+N Zones` or `+N Domains` now adds N domains.** Up to 1.9.9 only `PanelDNS +N
     Zones` did.
   - If customers choose **Domain Limit** or **Max Records Per Domain** at the order and one of the
     choices is text such as `No limit`, change its value to `unlimited` (Step 4). Other text now
     gives the product's limit, from the next package or addon change of the service.
   - The sign-in button of the server now opens your own PanelDNS. To see a customer's control
     panel, use **Open DNS control panel** on the service.
   - WHMCS's Server Sync compares the **Username** of a service, so the module stores the
     sub-client ID there as well: on Create, and in the nightly run for existing services. It
     **replaces** what Username holds on services of this module, where nothing else uses it. **Dedicated IP** stays the field the module reads.
   - A client's second DNS service now gets its own account instead of an error, on a PanelDNS that
     offers it. If you do not want that, set the product to one per client in WHMCS.
   - Customers whose WHMCS account is in Spanish, French, German, Portuguese or Chinese now see
     the DNS pages in that language, machine translated.
   - The customer's DNS pages are new. If you changed the module's templates, make your changes
     again in the new ones.

9. **1.11.0:** the main button for customers is now **Open DNS control panel**; the pages inside WHMCS are
   the second button, **Quick edit** (was Manage DNS). More customers will see the address of your
   portal, so [set up your own](#use-your-own-portal-address--do-this-before-you-sell) before you
   upgrade. Old links keep working. If your own texts or help pages name **Manage DNS**, change them.

### From 1.9.2 or earlier — the module was renamed

Up to 1.9.2 the module folder was `paneldns-reseller` while its functions were named
`paneldns_reseller_*`. WHMCS calls `<folder>_<Function>`, so it could not call them,
and WHMCS module names must be a single lowercase word anyway. From 1.9.3 the folder,
the main file and every function are **`paneldnsreseller`**. The display name in the
module dropdown is unchanged: *PanelDNS (Reseller — Sub-client DNS Hosting)*.

1. Upload the 1.9.3 ZIP — it creates `modules/servers/paneldnsreseller/`.
2. **Delete the old `modules/servers/paneldns-reseller/` folder.**
3. Point existing products and servers at the new name. Either run this SQL against
   the WHMCS database (back it up first):

   ```sql
   UPDATE tblproducts SET servertype = 'paneldnsreseller' WHERE servertype IN ('paneldns-reseller', 'paneldns_reseller');
   UPDATE tblservers SET type = 'paneldnsreseller' WHERE type IN ('paneldns-reseller', 'paneldns_reseller');
   ```

   …or let the module do it: it runs exactly these two updates (through WHMCS's
   database layer) on the next admin page load and at the start of the daily cron,
   once its hooks are loaded. The updates are idempotent and log a line to the
   Activity Log when they change anything.
4. Open each PanelDNS product → **Module Settings**, check that the module shows
   *PanelDNS (Reseller — Sub-client DNS Hosting)*, and click **Save Changes**. This is
   what makes WHMCS load the new folder's `hooks.php` — WHMCS detects a provisioning
   module's hooks only when a product using it is saved. If you skipped the SQL, this
   save also triggers the automatic migration of your other products and servers.
5. Check the API token's scopes against [the table in Step 1](#which-feature-needs-which-scope)
   — `records:read` and `records:write` were missing from earlier versions of this
   guide, and tokens created before PanelDNS 3.98.0 should be re-created.

Sub-client IDs stored on services (`tblhosting.dedicatedip`) are not touched.

---

## Troubleshooting

### Test Connection fails

- Check the **Hostname** field — no `https://`, no trailing slash, no port unless
  PanelDNS runs on a non-standard port
- Check the **Access Hash** — paste the token with no leading/trailing spaces
- **"API key unreadable"** — WHMCS could not decrypt the stored token. Paste the token into
  Access Hash again and save
- **"Authentication failed"** — the token is wrong, deleted or expired (90 days unless it is a
  billing module token, Step 1)
- Check that the token has the `sub_clients:read` and `sub_clients:write` scopes and is not
  limited to selected domains
- Check WHMCS Module Log for the exact error response from PanelDNS
- `REST API tokens is turned off on this platform.` — the PanelDNS operator has switched
  the API off for the whole instance; your token works again when they switch it back on
- `This token is restricted to specific IP addresses.` — add your WHMCS server's IP to
  the token's IP allowlist in PanelDNS (Account → Integrations → API tokens)

### CreateAccount returns an error

- **"Licence not active"** — your PanelDNS subscription has lapsed. Log in to
  PanelDNS and check your billing status. The module enters a 7-day grace period
  before blocking new provisioning.
- **"Zone limit exceeded"** — your reseller org has hit its own zone ceiling. Upgrade
  your PanelDNS plan or reduce the Domain Limit on your WHMCS product.
- **"This client already has a PanelDNS account (sub-client #N) on service #M"** —
  PanelDNS allows one sub-client per email address in an organisation. Since 1.10.0 a second
  service of the same client gets its own account (see below), so you see this only when your
  PanelDNS does not offer that yet, or when the two services are on different WHMCS servers.
  Upgrade service #M instead, or cancel the new order.
- **"PanelDNS gave no clear answer …"** or **"could not be asked whether this second DNS service has an
  account already"** — run **Create** again. It looks for an account that the last attempt may
  have made, and uses it.
- **"PanelDNS already has a sub-client with this email … no WHMCS service is linked
  to it"** — a sub-client with the client's email exists (e.g. created by hand in
  PanelDNS). It is not linked automatically, because WHMCS does not verify client
  email addresses. If you have confirmed the client owns it, enter the sub-client ID in
  the service's **Dedicated IP** field and run **Create** again (it is re-activated with
  the product's limits).
- **"… was used by this client's terminated service #N"** — a re-order after
  cancellation. Since 1.9.4 this is not re-linked automatically (the old link may itself
  have been made on email). If it is the same customer's account, enter the sub-client ID
  in Dedicated IP and run **Create**; the old service's pending grace-period deletion is
  skipped once a live service uses the sub-client.
- The sub-client ID is only ever read from **Dedicated IP**. A product custom field named
  `paneldns_sub_client_id` (read before 1.9.4) is ignored — clients can fill in custom
  fields on the order form.
- **"PanelDNS rate limit reached (retry in N seconds)"** — see
  [Rate limits](#rate-limits); run Create again after the wait.

### A second DNS service for the same client

Since 1.10.0, when a client who has a live DNS service orders another one on the same WHMCS
server, the new service gets an account of its own: its own domains, limits and records. In
PanelDNS its name ends in the number of the service, for example `(service #812)`; keep that when
you rename it before Create has finished. It has no password, so customers cannot sign in to it at the portal:
**Open DNS control panel** and **Quick edit** on the service open it. Its welcome email leaves
`{$dns_portal_url}` empty. The service tab shows **Second service**.

It counts as one more sub-client of your PanelDNS plan. Bulk Sync does not make second services: it
lists them for review, and you run **Create** on each.

### Client can't log in to the portal

- Click **Open DNS control panel** on the service in WHMCS Admin — if this works,
  SSO is functioning and the client is using the wrong credentials
- Customers need no PanelDNS password: they sign in to WHMCS and use **Open DNS control
  panel** or **Quick edit** on their service. For signing in at the portal itself, they set a
  password there with **Forgot Password**.

### A domain is "Not live yet"

The domain is saved in PanelDNS but is on no DNS server; the Activity Log says so too. Set your
organisation's default DNS server in PanelDNS (Step 3), or the product's **DNS Server ID**, then
put the domain on a server in PanelDNS, or delete and add it again.

### "Sent for approval" instead of a saved change

Your organisation reviews DNS changes, and the API token was made by a member whose changes need
approval. Create the token as the owner or an admin (Step 1). Waiting changes are under **Pending
Changes** in PanelDNS.

### Zones not created on domain registration

- Verify **Add New Domains Automatically** is set to `Yes` on the product
- Confirm the WHMCS module log shows a `AfterRegistrarRegistration` hook firing
- For a transfer, the zone is created only once WHMCS's domain sync cron marks the
  transfer completed (`DomainTransferCompleted`), not when it is ordered. Check that
  **Domain Sync** is enabled in WHMCS's automation settings.
- The client must have an **Active** paneldnsreseller service — the hook only fires
  if a provisioned service is found for that client
- The domain must be on that client's account. The Activity Log shows
  `auto-create zone … skipped` when it is not.
- If the client has **several** DNS services with Auto-Create on, the zone goes to the one
  ordered together with the domain. If none (or more than one) was, nothing is created and
  the Activity Log says `… they have several DNS services (#…) …`. Add the zone by hand in
  the right service.
- The token needs `zones:write`, and WHMCS must have loaded the module's hooks (save
  the product's Module Settings once — Step 4)

### Client cannot open the DNS pages

- **"This service is suspended, so you cannot change your DNS right now."** — the DNS pages and
  the control panel button work only for an **Active** service (since 1.9.6).
- **"Your user account does not have permission to manage DNS for this service."** — the
  signed-in user is not the account owner and lacks the **Perform Single Sign-On** permission on
  that account. The owner grants it under **Account → User Management**, or you can under the
  client's **Users** tab in the admin area.

### Client can't change the nameservers of a domain

The page says why. The most common reasons:

- **"This domain was not bought here …"** — the domain is not Active under the client's **Domains**.
- **"Your user account may not change domains …"** — see
  [What customers can do themselves](#what-customers-can-do-themselves).
- **"We could not read the current nameservers …"** — the registrar module of the domain did not
  answer WHMCS, or cannot report nameservers. The Module Log has the call.
- **"The nameservers were not changed …"** — the registrar refused. Its answer is in the Activity Log.
  A locked domain is a common reason.

### Terminate returns "sub-client #N was not deleted: …"

PanelDNS (3.106.1+) deletes a sub-client's zones when the sub-client is deleted. If one of
them cannot be deleted, it keeps the sub-client and says how many zones failed; the message
shows that. Run **Terminate** again; zones already deleted are gone. The grace-period job
retries the same way on the next night. Panel Sync zones are never deleted this way: they
go back to your org.

### Client can't add a zone

The client sees one of the lines below. The full reason is in the **Activity Log**
(`PanelDNS: refused zone …`).

- **"This domain isn't active on your account. Register or transfer it first."** The name is not a domain that
  is Active under the client's **Domains**, and the product's **Allow Domains Not
  in This Account** option is off. Either add the domain to the client's account, or tick
  the option if the product is meant for domains registered elsewhere.
- **"The transfer of … has not finished yet."** The domain is on the account as Pending
  Transfer. Wait for the transfer to complete, then add the zone.
- **"This name is not available here."** The name equals, contains or sits inside a zone
  that belongs to another sub-client or to your org. Or PanelDNS refused it as already
  existing; the zone may also be the client's own, so check their zone list. The Activity
  Log entry names the zone it overlaps.
- **"You have used all N domains in your plan."** The sub-client's zone limit is reached. Upgrade the
  service, or sell a zone pack (Step 9).
- **"We cannot add another domain right now."** Your own PanelDNS plan is full.
- **"We could not check this name right now."** A zone-list or domain lookup failed, so the
  module refused the name rather than guess. The Module Log has the failed call.

### Admin service tab shows "Not set up in PanelDNS yet"

- The sub-client ID is stored in the service's `Dedicated IP` field. If it's blank
  the service was never successfully provisioned.
- Run **Create** from the Module Commands tab, or use **Bulk Sync** (Step 7; it creates a
  sub-client, or lists an existing one with the same email for you to check).

---

## Uninstalling

1. Terminate all active services using this module (optional but recommended — this
   deletes the corresponding PanelDNS sub-clients)
2. Delete the `modules/servers/paneldnsreseller/` directory (and any leftover
   `modules/servers/paneldns-reseller/` from 1.9.2 or earlier) from your WHMCS install
3. Remove any products and server entries linked to this module from WHMCS Admin

The module creates no WHMCS database tables of its own. Sub-client IDs are stored
in the standard `dedicatedip` field of `tblhosting` and are removed when services
are deleted normally.
