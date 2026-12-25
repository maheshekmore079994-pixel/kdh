# Decisions & Assumptions

| ID | Decision | Why | Reversible? |
|---|---|---|---|
| D-01 | Laravel 13 + Livewire starter kit (Livewire 4, Flux free, Fortify) | Latest stable; official starter kit gives tested auth (login, reset, 2FA, confirm). | Yes |
| D-02 | No public registration, no passkeys, no email verification | Staff accounts are created by the admin; shop has no mail server configured. | Yes (Fortify features) |
| D-03 | Dev DB SQLite, prod MySQL 8 | No MySQL on the dev machine; migrations kept portable. | n/a |
| D-04 | Own lightweight roles: `users.role` + `users.permissions` JSON, Gates per module | Two roles only; avoids spatie/permission tables and complexity. | Yes |
| D-05 | Class-based Livewire components (not single-file ⚡ pages) for business modules | Easier testing and reuse; the kit's auth/settings pages stay as shipped. | Yes |
| D-06 | Money as DECIMAL strings handled with `bcmath`/`round(…,2)` helpers | Avoid float errors in INR calculations. | No |
| D-07 | Two-way desktop/server sync deferred to a future phase | Reliable sync and conflict handling for financial data is a separate project. | Future |
| D-08 | Desktop = NativePHP Desktop 2.x; temporary local SQLite, then hosted URL after migration | Lets the cafe start before hosting without bundling MySQL; later builds carry no server DB credentials. | Yes |
| D-09 | PDF via dompdf; exports via openspout | Light, no headless browser needed on shared hosting. | Yes |
| D-10 | Backups via spatie/laravel-backup to local disk (and optional S3/Drive later) | Standard, scheduled, tested. | Yes |
| D-11 | Tax disabled by default; GSTIN blank | No GST registration information supplied. | Config |
| D-12 | Invoice numbers `INV-YYYY-NNNNN`, jobs `JOB-YYYY-NNNNN`, etc. prefixes configurable | Unique, sortable, yearly reset optional. | Config |
| D-13 | Profit shown as "estimate" with documented exclusions | Service consumable costs are not tracked per job. | Doc |
| D-14 | Walk-in invoices can have no customer, but any balance due requires a customer | Dues must be attributable. | No |
| D-15 | Jobs optionally billed; one invoice per job | Keeps advance/balance tracking in one place (payments). | Yes |
| D-16 | Livewire views folder `resources/views/livewire`, routes under `/app` prefix | Clean separation from the public website. | Yes |
| D-17 | Toolchain installed via winget (php.new one-liner blocked by policy) | Safer: hash-verified installers. | n/a |
| D-18 | Shop jobs live in `service_jobs` (model `ServiceJob`) | Laravel's queue owns the `jobs` table. | No |
| D-19 | Walk-in bills must be settled in full; any balance due requires a customer | Enforced in POS after payment is recorded, not in `InvoiceService::create`, so job billing can create unpaid invoices for known customers. | No |
| D-20 | Date-range filters use `whereDate()` | Laravel stores `date` casts with a time part in SQLite; `whereBetween` on strings missed the last day. Works on MySQL too. | No |
| D-21 | Cancelling an invoice/purchase requires its payments to be reversed first | Keeps receipts and reversals explicit in the audit trail instead of implicit refunds. | Yes |
| D-22 | Exclude CSC branding and CSC-specific service claims until the owner confirms an independent licence | Avoids representing the business as a licensed CSC prematurely. | Yes |
| D-23 | Scan & Print payment confirmation creates a paid walk-in invoice + receipt (`invoice_id` on the order) | Rule 6/7: customer-upload money must appear in sales, receipts and the cashbook like counter money; no parallel ledger. | No |
| D-24 | Scan & Print enable flag and UPI ID live in `settings` (`scan_print.*`) and override `.env` defaults | The owner switches the service on/off and changes the VPA without a deploy; env keys stay as install defaults. | No |
| D-25 | Scan & Print is paid online through Razorpay (Orders API + Checkout + webhook); counter payment is an optional switch, off by default | Owner decision 2026-12-25: no "pay at counter" as the normal flow. Keys live encrypted in settings so the test account can be swapped for the shop's live account without a deploy; the server verifies both signatures and reconciles via the API, never trusting the browser. | No |
| D-26 | Automatic financial entries (gateway payments) are owned by an inactive non-login "Razorpay (automatic)" user | Every payment/invoice/audit row keeps a real actor (rule 7) without pretending an operator confirmed money they never saw. | No |
| D-28 | **KDH Desktop** = the print-agent process plus a WebView2 window showing the hosted KDH website (one installer, one tray icon, shortcuts "KDH Desktop"); the old NativePHP/Electron shell is left as is and not shipped | Owner request 2026-12-25: "our desktop app will start and will also hold the desktop agent in it". Reuses the web app instead of a second UI; the window is a locked-down presentation host (single https origin, no host objects, other https links to the default browser), see KDH_DESKTOP.md. Offline mode remains unimplemented. | Yes |
| D-27 | Automatic printing runs through the paired Windows print agent (device API `/api/print-agent/v1`); setup is a server-generated one-line PowerShell installer, printers are approved only by a human test print, automatic mode is switched on per device by an admin | Owner decision 2026-12-25: the manual agent setup was too much work; the system must install and prepare the agent itself. Safety invariants from PRINT_AGENT.md are kept: hashed single-use pairing codes, idempotent claims, one attempt per device/artifact, operator-only resolution of unknown outcomes, no payment access for devices. | No |

## Assumptions to confirm with the owner
- Single shop, single currency, no multi-branch.
- Before hosting, staff share the one main cafe Windows installation and log in with their own accounts.
- Receipts are printed on an 80 mm thermal printer or A4 laser; both templates provided.
- Opening hours, address, map, GSTIN, prices to be filled in Settings by the admin after installation.
