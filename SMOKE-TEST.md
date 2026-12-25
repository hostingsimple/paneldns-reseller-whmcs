# Smoke Test — PanelDNS Reseller Module

Run through this checklist after every install or upgrade. Each step should
complete without errors before you move to the next.

---

## Prerequisites

- WHMCS 8.7+ with at least one test client account
- PanelDNS reseller account with an API token (see INSTALL.md §1)
- Module installed and server configured (see INSTALL.md §2–4)
- Welcome email template created (see INSTALL.md §5)
- API token with all six scopes (`sub_clients:*`, `zones:*`, `records:*`)

---

## 0 — Upgrade from 1.9.2 or earlier only

1. Confirm `modules/servers/paneldns-reseller/` is **gone** and
   `modules/servers/paneldnsreseller/` exists
2. Run, against the WHMCS database:
   `SELECT COUNT(*) FROM tblproducts WHERE servertype IN ('paneldns-reseller','paneldns_reseller');`
   and the same for `tblservers.type`
3. ✅ Expected: both `0` (after the SQL in INSTALL.md → Upgrading, or after an admin page
   load once the hooks are registered); **Admin → Activity Log** shows
   "PanelDNS Reseller: migrated module name…" if the module did it
4. Open the PanelDNS product → **Module Settings**
5. ✅ Expected: module shows *PanelDNS (Reseller — Sub-client DNS Hosting)*; click
   **Save Changes** once so WHMCS loads the module's hooks

---

## 1 — Server connectivity

1. Go to **Admin → Setup → Products/Services → Servers**
2. Click **Edit** next to your PanelDNS server
3. Click **Test Connection**
4. ✅ Expected: success. If something needs attention (token expiry, no default DNS server, no
   email template) it says so (v1.10.0)
5. On a service, click **Check Setup** → ✅ the same result in the module command message

---

## 2 — Provision a test service

1. Create or pick a test client account in WHMCS
2. Place an order for the PanelDNS product as that client
3. In WHMCS Admin, approve / accept the order
4. Navigate to the service — status should be **Active**
5. ✅ Expected: service shows "Active"; no error in the Module Log

---

## 3 — Verify sub-client was created in PanelDNS

1. Log in to your PanelDNS dashboard
2. Go to **Sub-clients**
3. ✅ Expected: the test client's email appears in the list with status Active

---

## 4 — Welcome email

1. Check the test client's email inbox (or check WHMCS **Admin → Email Log**)
2. ✅ Expected: "PanelDNS Reseller Welcome" email with a link to the service page (not a sign-in link that expires) and the nameservers

If the email is missing: verify the template exists at
**Setup → Email Templates → "PanelDNS Reseller Welcome"** (see INSTALL.md §5).

---

## 5 — Admin service tab

1. Open the service in WHMCS Admin → Clients → [test client] → Services
2. Click the **PanelDNS** tab on the service detail page
3. ✅ Expected: one card with the sub-client ID, Status (Active), domains used/limit with a bar, the
   record total without one, and the domain names
4. Click **Show domains and records** → ✅ the same service page, now with the domains; click one →
   ✅ its records, no form or button to change them, and **Open in PanelDNS** opens the domain in
   your dashboard

---

## 5b — Usage Billing (v1.10.0, WHMCS 7.9+)

1. Open the test product, **Module Settings** → ✅ **DNS Domains** and **DNS Records** are listed as metrics
2. Switch both on without a price, and click **Refresh Now** under **Metric Statistics** on the test service
3. ✅ Expected: the numbers of the admin service tab, and no charge
4. Run the WHMCS cron → ✅ the same numbers, once per service, with the time of the run
5. Give two test services the same **Username** and run the cron → ✅ neither gets a new number

---

## 6 — Sign-in buttons for staff

1. In the list of servers, click **Open PanelDNS** (AdminSingleSignOn)
2. ✅ Expected: your own PanelDNS dashboard, on the page with your domains (sign in if asked)
3. On the service detail page, click **Open DNS control panel** (ServiceSingleSignOn)
4. ✅ Expected: PanelDNS opens signed in as the test client
5. Click **Resync Status** → ✅ success. Suspend the sub-client in PanelDNS, click it again → ✅ the
   service is Suspended in WHMCS too. Unsuspend the service afterwards

---

## 7 — Client area

1. Log in to WHMCS client area as the test client (or use the "Login as Client" button)
2. Open the PanelDNS product page
3. ✅ Expected:
   - **Open DNS control panel** is the main button, **Quick edit** the second; Quick edit opens the DNS pages
   - The service's menu, and the service list on the client's home page, have the same two in the same order,
     and none of them twice (v1.11.0)
   - "0 of 5 domains used, 0 records in total (up to 100 per domain)."
   - The nameservers are listed
   - No server name, IP address or username, and "PanelDNS" nowhere on the page (v1.10.0)
4. Look at the same page on a phone, and use it with the keyboard only
5. Open **Domains → [an active domain]** → ✅ **Open DNS control panel** and
   **Quick edit**, in the page and in the menu. The first opens the panel at that domain, the second its
   records in WHMCS. With a domain that is not in PanelDNS yet, both offer to add it

---

## 8 — Client area SSO

1. On the same product page, click **Open DNS control panel**
2. ✅ Expected: browser redirects to PanelDNS portal authenticated as the test client, and shows your own
   portal address
3. Open one of the DNS pages on a phone → ✅ the button to the DNS control panel is at the top
4. Put a token without the scope `sub_clients:write` in the server's Access Hash and click the button
   again → ✅ a message that offers **Quick edit**, from the service page, the menu and a domain's page

## 8b — User permissions (v1.9.6)

1. As the test client, invite a second user under **Account → User Management** with
   **View Products & Services** but without **Perform Single Sign-On**, and accept the
   invitation
2. Sign in as that user and open the DNS product
3. ✅ Expected: the overview shows usage and nameservers but no **Open DNS control
   panel** or **Quick edit** button. Opening `…&customAction=zones` or
   `…&customAction=sso` directly shows "Your user account does not have permission to
   manage DNS for this service."
4. Grant the user **Perform Single Sign-On** and reload
5. ✅ Expected: both buttons appear and work

---

## 9 — Resend Welcome Email

1. In WHMCS Admin on the service detail page, click **Resend Welcome Email**
2. ✅ Expected: green "success" result; test client receives another welcome email

---

## 10 — Suspend / Unsuspend

1. In WHMCS Admin, suspend the test service
2. ✅ Expected: sub-client status in PanelDNS becomes "suspended"
3. Unsuspend the service
4. ✅ Expected: sub-client status returns to "active"
5. Suspend the service again with the reason `Abuse test`. Create an Add Funds invoice
   for the test client, or any invoice that is not for this service, and mark it paid
6. ✅ Expected: the service stays Suspended in WHMCS and the sub-client stays "suspended"
   in PanelDNS (v1.9.5: the module has no invoice hook). Unsuspend it by hand afterwards
7. Optional, with **Enable Suspension** and **Enable Unsuspension** on in Automation
   Settings: give the service an overdue invoice and let the WHMCS cron suspend it
   ("Overdue on Payment"), then mark that invoice paid
8. ✅ Expected: WHMCS unsuspends the service at once, the Module Log shows
   `UnsuspendAccount`, and the sub-client returns to "active"
9. While the service is Suspended, open its product page in the client area
10. ✅ Expected: "This service is suspended, so you cannot change your DNS right now." and a link
    to the invoices; no DNS buttons; `…&customAction=zones` shows the same notice
11. Suspend the service, then set the sub-client to **active** in the PanelDNS dashboard
    and run the WHMCS cron (`php -q crons/cron.php` with the daily jobs)
12. ✅ Expected (v1.9.6): the service stays **Suspended** in WHMCS, the sub-client is
    "suspended" again in PanelDNS, and the Activity Log has `drift fixed: sub-client
    suspended again in PanelDNS`. Unsuspend the service afterwards

---

## 11 — Create a zone in the embedded manager

1. Give the test client a domain under **Domains** with status **Active** (e.g. add
   `test-paneldns.example` by hand in the admin area)
2. In the client area, click **Quick edit**. ✅ The domain is listed under **Your other domains**;
   click **Add**
3. ✅ Expected: the domain's records page opens with the nameservers to set; the PanelDNS
   dashboard shows the zone, on a DNS server; the domain is not marked "Not live yet"
4. Refresh the page → ✅ nothing is sent again
5. With **Records for New Domains** set on the product, ✅ those records are there

## 11b — Zone ownership (v1.9.5)

With **Allow Domains Not in This Account** off (the default):

1. **Add a domain** with a name that is not on the test client's account
2. ✅ Expected: "This domain isn't active on your account. Register or transfer it first."; nothing is created in
   PanelDNS; the Activity Log has `PanelDNS: refused zone … not an Active domain on the
   client's account`
3. Set the test domain to **Pending Transfer** and try again → ✅ "The transfer of … has not
   finished yet."; set it back to Active

Tick the option on the product, then, with a second test client whose service has a zone
`other-customer.example` in PanelDNS:

4. **Add a domain** `shop.other-customer.example` as the first client
5. ✅ Expected: "This name is not available here." and nothing else about the other zone; the
   Activity Log names the zone it overlaps
6. **Add a domain** with the first client's existing zone name again → ✅ the same generic line (not
   "Zone already exists.")
7. Untick the option again

---

## 12 — Create a DNS record

1. Click **Manage** next to the zone
2. Add an A record: name empty, value `1.2.3.4`
3. ✅ Expected: "Record added." and the record in the table, still on that domain's page
4. Click **Edit**, change the value to `not-an-address` and save
5. ✅ Expected: an error, with the form still on **Edit this record** and your text in it. Enter
   `1.2.3.5` → ✅ "Record saved." and no second record
6. ✅ Expected: records PanelDNS protects, such as the domain's own NS records, say why they are
   locked and have no buttons

---

7. Add an SRV record → ✅ separate fields for weight, port and server. Switch JavaScript off, choose
   CAA and press **Show the fields for this type** → ✅ the CAA fields, and nothing is saved
8. Change an MX record to type A → ✅ no priority on it in PanelDNS
9. Add a TXT record with quotes and `&` in it → ✅ the same text in PanelDNS, no `&quot;` or `&amp;`

---

## 12a — Move a domain here (v1.10.0)

Use a real domain that is Active on the test client's account, has a registrar module in WHMCS,
and may be offline for a day.

1. On its page, click **Copy the records your domain has now**, then **Find my records**
2. ✅ Expected: its records within about ten seconds, with tick boxes; nothing is added yet
3. Untick one and click **Add the ticked records** → ✅ only the others are added
4. **Set up email for Google Workspace or Microsoft 365** → choose Google. ✅ A list of changes, one
   SPF record that keeps the senders it had, and a tick box if an old mail server would go
5. **Change or check the nameservers** → ✅ the present nameservers and yours, side by side. Tick
   the box and change them → ✅ they are changed at the registrar, and the Activity Log has a line
   with both lists
6. **Check now** → ✅ "Not yet" or "Yes, your domain points here"
7. As a user who has **Perform Single Sign-On** but may not manage domains, open the same page →
   ✅ no button to change them. Give the user the domain permission → ✅ the button appears

---

## 12a-2 — History, redirects and languages (v1.10.0)

Needs a PanelDNS that offers them; with an older one ✅ the links are not there and no page fails.

1. Change a record, then open **Change history** → ✅ the change at the top, "By: you", old and new value
2. Click **Undo** → ✅ the record is back; the change says it has been undone
3. Change a record in the PanelDNS dashboard → ✅ "By: our team"
4. Open **Web redirects**, add one from `old` to a page of yours → ✅ it is listed, and works within an hour
5. **Open in DNS control panel** → ✅ the portal opens at this domain
6. Set the test client's language to Spanish and open the DNS pages → ✅ Spanish; the admin service tab
   stays English

---

## 12b — Import a BIND zone file

1. On the domain's page click **Import**, paste
   `www 3600 IN A 192.0.2.10`
2. Tick the confirmation and click **Import records**
3. ✅ Expected: "Import finished." and the records page lists the imported record
4. Paste more than 51,200 characters of text and submit
5. ✅ Expected: an error that names the limit, your text still there — and no `POST …/import` entry in the Module Log

---

## 13 — WHMCS Sync (ListAccounts)

1. Open WHMCS's Server Sync for your PanelDNS server
2. ✅ Expected: the test sub-client appears in the results and matches the WHMCS service
3. If the org has more than 50 sub-clients: ✅ the count equals the PanelDNS dashboard's
   sub-client count (not 50)

---

## 13b — Second DNS order by the same client

1. Order the PanelDNS product a second time as the same test client and accept it
2. ✅ Expected (v1.10.0, PanelDNS with second services): Create succeeds, Dedicated IP holds a new
   sub-client ID, and the first service keeps its own. The welcome email has no portal address.
   **Open DNS control panel** on each service opens its own domains
3. ✅ Expected with an older PanelDNS: Create fails with "This client already has a PanelDNS account
   (sub-client #N) on service #M … Upgrade service #M instead" — not "HTTP 422" — and the
   new service's Dedicated IP stays empty
4. Terminate the second test service → ✅ the first one and its domains are still there

---

## 13c — No linking by email (v1.9.4)

1. Create a second WHMCS test client whose email is the first test client's email in a
   different case (or, if WHMCS refuses, create a sub-client by hand in PanelDNS with an
   email the second client uses). Give it an **Active** PanelDNS service with an empty
   Dedicated IP.
2. Click **Bulk Sync (all services on this server)** on any service of that server
3. ✅ Expected: `Needs review (not linked): 1 … service #N: sub-client #M has this
   client's email` — and the service's Dedicated IP stays empty; **Resync Status** on
   it says "Not set up in PanelDNS yet."
4. Run **Create** on that service
5. ✅ Expected: it fails with a message naming sub-client #M; Dedicated IP stays empty
6. Delete the second test client and service

---

## 14 — Terminate

1. Make sure the test sub-client still has at least one zone, then terminate the test
   service in WHMCS Admin
2. If grace period = 0: ✅ Expected: the sub-client's zones are deleted, then the
   sub-client, immediately. The PanelDNS dashboard shows none of its zones left as
   org-level zones (v1.9.6)
3. If grace period > 0: ✅ Expected: sub-client shows "suspended" in PanelDNS (its zones
   still resolve); the zones and then the sub-client are deleted after the nightly cron
   passes the deadline

---

## Module log check

After running the above steps, check **Admin → System Logs → Module Log**
and filter by module name `paneldns`:

- ✅ No unexpected errors
- ✅ API calls show redacted Authorization headers (no raw token in logs)
- ✅ `?search=` parameters show `[REDACTED]` (not raw email addresses)
- ✅ `sso-token` entries show `"login_url":"[REDACTED]"` — no `/sso/consume` link (v1.9.6)
