# Scan & Print — Phase 1

The feature is isolated from counter invoices, service jobs and the existing operator tools. No gateway, webhook, payment initiation API, or automatic printer agent is included.

## Enable in a test environment

Install Poppler tools (`pdfinfo` and `pdftoppm`), e.g. `sudo apt install poppler-utils` on Ubuntu. On Windows install a trusted Poppler build and set the full executable paths. Keep Poppler patched, run the application under a restricted service account, and do not grant the web user shell privileges beyond the configured processes.

Set environment variables:

```dotenv
SCAN_PRINT_ENABLED=true
SCAN_PRINT_UPI_ID=
# SCAN_PRINT_PDFINFO=/usr/bin/pdfinfo
# SCAN_PRINT_PDFTOPPM=/usr/bin/pdftoppm
```

Pricing is read directly from the existing active service catalogue (Xerox & Printing category, slug `xerox-printing`). Black & white printing uses code `KDH-RC-004` when present, otherwise the unique exact name `Black & white printing`; colour uses the unique exact name `Colour printing`. Both must have unit `page`, an active service/category and a valid positive default price (₹0.01–₹1,000). Admins set ₹5 and ₹10 respectively in the master; no Scan & Print price environment variables are needed. Missing/inactive/ambiguous or invalid entries disable that option; Xerox is never a fallback. Existing orders retain their original price snapshot. No production catalogue rows are written by this feature; verify the master before enabling. CI populates ₹5/₹10 only in its disposable test database. UPI is disabled unless the shop's verified VPA has been configured. No real payment account is preconfigured. Enable only in a deliberate environment. Run migrations, clear/cache configuration as appropriate, and ensure the existing per-minute Laravel scheduler is active. Configure PHP/Nginx upload limits for 10 MB files (including multipart overhead).

- Public link: `/scan-print` (use HTTPS in production).
- Operator: `/app/scan-print` or sidebar **Scan & Print**. The separate `/app/scan-print/qr` page contains a printable branded poster and the live catalogue rates, while the operator page lists orders. The QR points to the permanent public upload URL; keep that URL stable. Jobs permission is required for orders; Billing permission is additionally needed to confirm money received.
- Customer submits one PDF/JPEG/PNG, chooses page range, copies and colour. Server verifies PDF page count with pdfinfo, rejects encrypted/unreadable documents, and snapshots prices. Show the amount before paying. A UPI intent opens a locally installed UPI application; it doesn't verify payments.
- Cash: verify cash received. UPI: verify actual receipt in PhonePe/bank and enter the unique transaction reference, not a customer screenshot alone. The amount shown is the full order price.
- Use the manual printing fallback on a paid print order, download the file, then print locally using the listed settings. Complete only after checking physical output. Failed prints can be retried without another payment. The print claim is atomic; it does not prevent physical reprints made manually in another application.
- Unpaid orders can be cancelled. For paid cancellations, refunds are outside the Phase 1 workflow; resolve manually and reconcile before any additional payments. Orders remain separate from accounting/POS totals until an explicit integration is added.
- Uploaded files are private and inaccessible after 24 hours; the scheduler removes them on its next successful run. The order and payment metadata are retained for reconciliation. Operators must delete local downloads after printing; server pruning cannot delete shop-PC files. Backups must exclude these files (existing backup is DB-only).

## Verification

`php artisan test --filter=ScanPrintTest`, then `composer ci:check`. Test an actual two-page PDF and PNG/JPEG, cash, UPI (verified receipt), QR on a separate phone, one retry, expiration, and printing on the shop printer before enabling public access.

No merge/deploy is required to review this branch.

The operator preview opens in a modal. Order actions update the affected card without navigating away when JavaScript is available. Automatic printing and customer multi-file preparation are not included in this UI increment; see `SCAN_PRINT_AUTOMATION.md`.

## Self-service preparation

Use the unchanged shop QR URL, then open the multi-document editor. The browser combines selected PDF/JPG/PNG pages into A4 sheets with crop, rotation and orientation; each document has independent colour and copy settings, with visual drag-crop for images and numeric crop for PDFs. The private draft is rendered by Poppler and priced from the master before approval. Unconfirmed drafts expire after 15 minutes, confirmed documents within 24 hours of upload. The stored draft digest is checked at approval. Confirming twice does not create duplicate orders. No gateway or automatic printer dispatch is enabled. The server stores ordered print parts under one payment/order, with serial manual processing, per-part failures and retries, and no repeat charge. Inspect all pages before confirming (interactive PDF annotations may not render). Prepared PDF data is limited to 10 MB total. Automated device dispatch remains disabled.

Prepared print parts record their immutable artifact UUID, byte length, digest and server-inspected uniform A4 orientation for the future print-agent contract. This does not sanitize arbitrary PDF internals or enable device dispatch; those remain acceptance gates.
