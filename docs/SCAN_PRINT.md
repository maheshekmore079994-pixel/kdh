# Scan & Print

Customers scan the shop QR, upload one PDF/JPEG/PNG from their phone, choose pages, copies and colour, and collect
the print at the counter. Money is confirmed by an operator; nothing is charged automatically. No gateway, webhook,
payment initiation API or automatic printer agent is included (print agent: see `PRINT_AGENT.md`).

## Switching it on (admin)

1. Install Poppler (`pdfinfo` and `pdftoppm`) on the server: `sudo apt install poppler-utils` on Ubuntu; on Windows
   install a trusted Poppler build and point `SCAN_PRINT_PDFINFO` / `SCAN_PRINT_PDFTOPPM` at the executables.
   **Settings → Scan & Print** shows a live check for both tools. Without Poppler, PDF uploads are rejected
   (images still work).
2. Set per-page prices in **Services & prices**: category *Xerox & Printing* (slug `xerox-printing`), services
   **Black & white printing** (code `KDH-RC-004` when present, otherwise the unique exact name) and
   **Colour printing**, both with unit `page`, active, and a price between ₹0.01 and ₹1,000. A missing, inactive,
   ambiguous or invalid entry disables that option; Xerox is never used as a fallback. Prices are snapshotted per order.
3. Open **Settings → Scan & Print**, switch on *Accept customer uploads*, optionally enter the shop UPI ID (VPA).
   The UPI button is offered to customers only when a syntactically valid VPA is saved. Settings override the
   `.env` keys below, which remain as defaults for fresh installs:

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

- **Collect** (amber): press *Received ₹x* (Billing permission). Cash asks for confirmation; UPI opens a modal for the
  transaction reference, which must be unique. Check the money actually arrived in the shop UPI app/bank first.
- **Paid · print now** (sky): *Print now* claims the order for you (one operator at a time), then *Open print file*
  downloads the file with the settings to use (A4, single-sided, page range, copies, colour). Press *Printed OK*
  after checking the physical output, or *Failed* to release it for a retry without another payment.
- **Preview** opens any page of the document in a modal without claiming it.
- Unpaid orders can be *Cancelled*. Paid orders are not refunded here: reverse the receipt on the linked invoice
  (Payments → reverse with reason) and resolve at the counter.

## Accounting integration (D-23)

Confirming a payment creates, in one transaction, a **paid walk-in invoice** (one service line "Black & white
printing (Scan & Print #id)" or "Colour printing (…)", quantity = pages × copies, unit `page`, unit price from the
order snapshot, no tax) and a **receipt** with the chosen payment method (cash/upi must be active in Lists &
categories) and the UPI reference. The order stores `invoice_id`. Sales, receipts, the daily cashbook and the
profit estimate therefore include Scan & Print automatically; there is no separate Scan & Print total to reconcile.
The invoice total is asserted equal to the order amount; any mismatch aborts the confirmation.

## Customer flow (`/scan-print`, public)

Branded mobile-first page: file picker, B&W/colour choice with per-page rates, copies, optional page range, optional
name, cash/UPI choice and a live estimate (final total is computed server-side after the page count is verified with
pdfinfo). The status page shows a large order number, the three steps (pay → print → collect), a UPI intent button
with the exact amount when applicable, and refreshes itself every 15 s while active. Orders from one browser session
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
