# Scan & Print

Customers scan the shop QR, upload one PDF/JPEG/PNG (or prepare several in the editor) from their phone, **pay
online on the phone (Razorpay: UPI, cards, net banking, wallets)** and collect the print at the counter. Paying at
the counter (cash or manual UPI confirmed by an operator) is an optional extra that is off by default. The shop
never initiates a payment and never sees card or UPI credentials; Razorpay Checkout runs on the customer's phone.
Paid orders are printed **automatically by the shop PC** once the print agent is paired (section below); manual
printing from the queue stays available as the fallback.

## Switching it on (admin)

1. Install Poppler (`pdfinfo` and `pdftoppm`) on the server: `sudo apt install poppler-utils` on Ubuntu; on Windows
   install a trusted Poppler build and point `SCAN_PRINT_PDFINFO` / `SCAN_PRINT_PDFTOPPM` at the executables.
   **Settings → Scan & Print** shows a live check for both tools. Without Poppler, PDF uploads are rejected
   (images still work).
2. Set per-page prices in **Services & prices**: category *Xerox & Printing* (slug `xerox-printing`), services
   **Black & white printing** (code `KDH-RC-004` when present, otherwise the unique exact name) and
   **Colour printing**, both with unit `page`, active, and a price between ₹0.01 and ₹1,000. A missing, inactive,
   ambiguous or invalid entry disables that option; Xerox is never used as a fallback. Prices are snapshotted per order.
3. Open **Settings → Scan & Print**, switch on *Accept customer uploads* and paste the **Razorpay Key ID + Key
   Secret** (test pair `rzp_test_…` until the shop's own account is approved, then the live pair; no deploy needed).
   Add a webhook in the Razorpay dashboard with the URL shown on that page, events `payment.captured` and
   `order.paid`, and paste its secret too. *Test keys* checks the credentials. Secrets are stored encrypted and
   never written to the audit log. Optionally switch on *Pay at the counter* (cash / manual UPI with the shop VPA).
   Settings override the `.env` keys below, which remain as defaults for fresh installs:

```dotenv
SCAN_PRINT_ENABLED=false
SCAN_PRINT_UPI_ID=
# SCAN_PRINT_PDFINFO=/usr/bin/pdfinfo
# SCAN_PRINT_PDFTOPPM=/usr/bin/pdftoppm
```

4. Print the A4 poster from **Scan & Print → Shop QR & rates** and keep it at the counter. The QR points to the
   permanent public URL `/scan-print`; prices are deliberately not printed on it. When uploads are enabled the
   public website also shows a *Scan & Print* link in the navigation and a *Print from your phone* hero button.
5. Make sure the per-minute scheduler runs (file expiry) and PHP/Nginx accept 10 MB uploads plus multipart overhead.

## Operator flow (`/app/scan-print`, Jobs permission)

The queue is a Livewire page that refreshes every 15 seconds and lists orders with tabs *Waiting*, *Paid · to print*,
*Printed*, *All* plus search by order number, pickup name or reference. Each card shows the order number, pickup
name, pages × copies, colour, amount, file expiry and the linked invoice once paid.

- **Awaiting online payment** (amber): nothing to do; the card turns to *Paid · print now* by itself when Razorpay
  confirms (checkout signature, webhook or the 15-second refresh). *Check payment* asks Razorpay directly when a
  customer says they paid but the browser closed. Online orders can never be marked paid by hand.
- **Collect ₹x CASH/UPI** (amber, only when counter payment is on): press *Received ₹x* (Billing permission). Cash
  asks for confirmation; UPI opens a modal for the transaction reference, which must be unique. Check the money
  actually arrived in the shop UPI app/bank first.
- **Paid · print now** (sky): with a shop PC paired and automatic printing on, documents show *Waiting for the shop
  printer…* and print by themselves (*Printing automatically*, *In the printer queue*, *Printer reports printed*);
  *Print manually* remains available. Otherwise *Print now* claims the order for you (one operator at a time), then *Open print file*
  downloads the file with the settings to use (A4, single-sided, page range, copies, colour). Press *Printed OK*
  after checking the physical output, or *Failed* to release it for a retry without another payment.
- **Preview** opens any page of the document in a modal without claiming it.
- Unpaid orders can be *Cancelled*. A paid **online** order that has not been printed can be **Refunded** (Billing
  permission, reason required): the full amount goes back through Razorpay, the receipt is reversed, the bill is
  cancelled with the reason and the order is closed. Paid counter orders are refunded by reversing the receipt on
  the linked invoice (Payments → reverse with reason) and returning the cash.

## Automatic printing (shop print agent, D-27)

The Windows tray app from the separate `kdh-print-agent` repository prints paid, finalized A4 artifacts on the shop
printer without anyone touching the queue. The server side lives at `/api/print-agent/v1` (contract
`print-agent-v1.openapi.json`, semantics `PRINT_AGENT.md`): `App\Services\PrintAgent\PrintAgentService`,
`App\Http\Controllers\Api\PrintAgentController`, middleware `AuthenticatePrintDevice`, tables `print_devices`,
`print_pairing_codes`, `print_attempts`, `print_attempt_events`, `print_idempotency_keys` and
`scan_print_parts.print_attempt_id`.

**Setting up the shop PC (one command; the same package is KDH Desktop, D-28):**

1. **Settings → Scan & Print → Shop printer** → name the PC → *Create setup command*. A single-use pairing code
   (`KDH-XXXX-XXXX-XXXX-XXXX`, 20-minute expiry, stored hashed) is embedded in a PowerShell one-liner:
   `$env:KDH_PAIRING_CODE = '…'; irm https://<server>/scan-print/agent/setup.ps1 | iex`. The code sits in the
   shell session only, never in a URL or log.
2. On the shop PC, paste it into Windows PowerShell as the user who stays logged in at the counter. The script
   (`resources/print-agent/setup.ps1.stub`, served by `PrintAgentSetupController`) installs the .NET 10 Desktop
   Runtime per-user if missing (official `dotnet-install.ps1`), downloads the agent package from this server
   (`/scan-print/agent/package`, SHA-256 from `/scan-print/agent/manifest`), downloads the pinned SumatraPDF
   release from its official site and verifies the zip and exe hashes in `config/print-agent.php`, runs
   `KdhPrintAgent.exe setup --server … --code … --sumatra … --sumatra-sha … --autostart` (enrols, pins the engine,
   registers start-with-Windows), installs the Microsoft Edge WebView2 Evergreen runtime if the PC has none
   (Microsoft-signed bootstrapper; the only step that may show a Windows permission prompt), creates "KDH Desktop"
   shortcuts (Start menu + desktop) and starts the app. `config/print-agent.php` pins the SumatraPDF hashes, the
   dotnet channel and the bootstrapper URL.
3. The agent opens the **printer wizard**: choose the black & white printer (best candidate pre-selected), print the
   watermarked test page, confirm it came out right; repeat or skip for colour. Only a passed test print makes a
   mode ready; virtual, receipt and dual-alias queues are refused.
4. Back in Settings the device shows *Online* with its tested modes; press **Turn on automatic printing**
   (admin, audited). Heartbeats alone can never enable it. The KDH Desktop window (hosted site in WebView2, see
   KDH_DESKTOP.md) opens after the wizard; the worker keeps printing whether or not the window is open.

**How a document gets printed:** the agent heartbeats every few seconds and claims the next eligible artifact
(order paid, unexpired, not purged; part has a finalized A4 PDF, is `queued`, matches a ready mode and every
earlier part of the same order is completed). Claiming marks the part/order `printing` with no operator, so the
manual *Print now* is blocked and vice versa. It downloads exactly those bytes (ownership, state and expiry are
re-checked; `no-store`), asks for a short *begin* authorisation (SHA-256 must match; 3-minute window), prints
through SumatraPDF and reports what the Windows spooler said: `spool_submitted`, `spooler_reported_printed`
(part completed, order rolls to the next part or `completed`), `failed_before_submission` (part `failed` with the
reason shown in the queue; operator presses *Send to printer again* or prints manually) or `ambiguous` (part stays
held; the queue says *Outcome unknown · check the printer* and the operator settles it with *It printed* /
*Print again*). Every mutating call carries an `Idempotency-Key`; the same key replays the stored answer, a
different body is 409. Claims that never reach *begin* within 10 minutes are released by `scan-print:prune`.
Revoking a device (reason required) blocks it immediately and releases its unstarted claims. Payment, refunds and
customer data are out of the device's reach by construction; it only ever sees artifact ids, digests and settings.

Legacy quick uploads without a prepared artifact (no-JavaScript fallback, encrypted PDFs) are printed manually.
Feature tests: `tests/Feature/PrintAgent/PrintAgentApiTest.php`.

## Online payment (Razorpay, D-25)

- **Order**: when the customer opens the status page of an unpaid online order, the server creates a Razorpay
  order for the exact paise amount (`receipt` `SP-<id>`, auto-capture) once and stores `gateway_order_id`.
  A gateway outage shows a retryable message; the upload itself never depends on Razorpay.
- **Checkout**: the page loads `checkout.razorpay.com/v1/checkout.js` and opens it with the shop key, order id and
  amount. The success handler posts payment id, order id and signature to `/scan-print/payment/verify`; the server
  recomputes HMAC-SHA256(`order_id|payment_id`, key secret) and only then records the payment.
- **Webhook** `/scan-print/webhooks/razorpay` (CSRF-exempt, signature over the raw body with the webhook secret)
  records `payment.captured` / `order.paid` the same way, so a closed browser still ends in a paid order.
- **Reconciliation**: *Check payment* (operator) and *Paid already? Check payment* (customer) list the order's
  payments at Razorpay and record a captured one. All three paths call the same idempotent
  `ScanPrintWorkflow::confirmOnlinePayment()`; a payment id is billed once, a second payment for an already paid
  order is only logged (`scan-print.duplicate_payment`) for a manual refund.
- **Actor**: automatic entries are owned by the inactive, non-login user *Razorpay (automatic)*
  (`App\Support\SystemActor`), so every invoice, receipt and audit row still names who did it.
- **Refund**: `POST /payments/{id}/refund` for the full amount, then receipt reversal + invoice cancellation in one
  transaction; the order becomes `payment_status=refunded`, `print_status=cancelled`.
- **Modes**: the key prefix decides. `rzp_test_` shows a *Test mode* banner to customers and operators and moves no
  money; `rzp_live_` is production. Switching is a settings change.

## Accounting integration (D-23)

Confirming a payment creates, in one transaction, a **paid walk-in invoice** (one service line "Black & white
printing (Scan & Print #id)" or "Colour printing (…)", quantity = pages × copies, unit `page`, unit price from the
order snapshot, no tax) and a **receipt** with the chosen payment method (`online` for Razorpay, created by the migration; cash/upi must
be active in Lists & categories) and the gateway payment id or UPI reference. The order stores `invoice_id`. Sales, receipts, the daily cashbook and the
profit estimate therefore include Scan & Print automatically; there is no separate Scan & Print total to reconcile.
The invoice total is asserted equal to the order amount; any mismatch aborts the confirmation.

## Customer flow (`/scan-print`, public)

Branded mobile-first page: file picker, B&W/colour choice with per-page rates, copies, optional page range, optional
name, payment choice (online first; cash/UPI only when enabled) and a live estimate (final total is computed server-side after the page count is verified with
pdfinfo). The status page shows a large order number, the three steps (pay → print → collect), the *Pay ₹x securely*
Razorpay button (or a UPI intent button / "pay at the counter" for counter orders), and refreshes itself every 15 s
while waiting for the print. Orders from one browser session
are grouped by a short guest reference. Files are private and are deleted after 24 hours; order and payment metadata
are kept for reconciliation. Backups exclude uploaded files (DB-only backup).

## Verification

`php artisan test --filter=ScanPrint` (Poppler on PATH for the PDF test), then `composer ci:check`. Before going
live, test on a real phone: a two-page PDF and a photo, cash and UPI (verified receipt), the QR poster, one failed
print retry, expiry, and the shop printer.

**Browser acceptance** (`tests/browser/scan-print-smoke.mjs`, headless Chrome/Edge, never against production): drives
the whole flow end to end — mobile guest upload, the multi-document editor, cash PNG order, UPI PDF order with the
exact intent link, operator login, QR poster, page preview, "Received" (cash confirm, UPI reference modal), "Print
now" → "Failed" → retry → "Printed OK", exact print-file download and the customer's "Ready!" status. It needs a
disposable database with the fixture rates (₹5 B&W, ₹10 colour) and the UPI ID `smoke@example`:

```
set DB_DATABASE=<temp>\smoke.sqlite  SCAN_PRINT_ENABLED=true  SCAN_PRINT_UPI_ID=smoke@example
set SCAN_PRINT_TEST_FIXTURES=true  CACHE_STORE=array  SESSION_DRIVER=file  APP_URL=http://127.0.0.1:8124
php artisan migrate --seed --force && php tests/browser/seed-scan-print-user.php
php artisan serve --host=127.0.0.1 --port=8124 --no-reload      # Poppler on PATH
npm run test:scan-print-browser                                 # SCAN_PRINT_URL overrides the port
```

## Self-service preparation (multi-document editor)

From the same QR URL the customer can open **/scan-print/editor**: the browser combines selected PDF/JPG/PNG pages
onto A4 sheets (rotate, crop, orientation, per-document colour and copies, pdf-lib in the browser), uploads the
prepared PDFs as a private **draft** (15-minute quote, SHA-256 and byte length recorded per part), shows a
server-rendered preview of every final page, and the customer confirms the quote. Confirmation creates one order
with ordered **print parts**; a mixed order has one payment (one invoice with one line per document) and the parts
are printed strictly in sequence with their own claim/complete/fail so a jam never re-prints finished parts.
Expired drafts and orphan files are swept by `scan-print:prune`. Nothing here sanitises arbitrary PDF internals or
dispatches to a printer (see `SCAN_PRINT_AUTOMATION.md`, `PRINT_AGENT.md`, `KDH_DESKTOP.md`).
