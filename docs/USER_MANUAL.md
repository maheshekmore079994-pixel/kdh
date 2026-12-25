# User Manual — KHADAVLI DIGITAL HUB Business System

For shop operators and the administrator. Until hosting is ready, use the Windows desktop app on the main
cafe PC; it runs locally and does not need internet for billing, jobs, inventory or reports.

## 1. Logging in
1. Open **Khadavli Digital Hub** from the Windows Start menu. On first launch, create the administrator account.
   After hosting is ready, the administrator may instead give you a web address such as `https://your-domain/login`.
2. Enter your email and password. If two-factor authentication is enabled on your account, enter the 6-digit
   code from your authenticator app.
3. Use **My account** (bottom of the sidebar) to change your password, enable 2FA or switch light/dark mode.
4. Forgot your password? Use **Forgot your password?** on the login page (requires email to be configured) or
   ask the administrator to set a new one in **Users**.

## 2. Dashboard
Shows today's sales (bills issued), receipts (money actually received, split by Cash / UPI / Bank),
expenses, estimated profit, job counts, customer dues and low-stock products. Change the period with the
selector at the top right. Quick buttons: **New bill**, **New job**, **Add expense**, **Add customer**.

## 3. Making a bill (POS)
1. **Billing → New bill (POS)**.
2. Tap services or products on the left. Services with price variants (A4 / A3, single / double side…) are
   listed per variant. Items without a configured price open with an empty price box: type the price.
3. Adjust quantity, price and discount per line. Add a bill-level discount or notes if needed.
4. Customer is optional for walk-in bills that are paid in full. To leave a balance due, pick or add a
   customer (type name or mobile; "Add new customer" appears if not found).
5. Enter the amount received now and the payment method (Cash, UPI, Bank transfer, Other). **Full** fills
   the total. Enter a UPI reference if you have one.
6. **Save & print**. The receipt opens for printing automatically. Use the **Print** menu on the invoice page
   for A4 or PDF.

Rules: tax is added only if the administrator enabled it in **Billing & tax**. Product lines reduce stock.

## 4. Invoices and payments
- **Billing → Invoices** lists all bills with status (Unpaid, Partially paid, Paid, Cancelled). Filter by
  status, date or search by number, customer or mobile.
- Open an invoice to **Record payment** (full or partial), **Reverse** a wrong payment (reason required) or
  **Cancel invoice** (reason required; all payments must be reversed first; stock items return to inventory).
- **Billing → Payments** shows every payment received with the method and who received it. Reversed
  payments are hidden by default and never counted in totals.

## 5. Jobs (work to deliver later)
1. **Jobs → New job**: pick the customer (required), service and variant, describe the work, quantity and
   price, expected delivery date and who will do it.
2. From the job page: **Bill this job** creates the invoice; **Record payment** takes an advance.
3. Move the job through **Processing → Completed → Delivered**. Each change is recorded with time and user.
   Cancelling asks for a reason. Delivering with a balance due shows a warning.
4. **Job receipt** prints an A5 slip for the customer with the job number and balance.
5. Attach scanned documents under **Documents** on the job page (PDF/JPG/PNG/DOCX/XLSX).

## 6. Customers
**Customers** lists everyone with their outstanding due. Open a customer to see bills, jobs, payments and
documents. Mobile numbers must be unique; the form warns if a number already exists.
Never store passwords, OTPs, PINs or bank details in notes.

## 7. Expenses
**Expenses → Add expense**: date, category, description, amount, how it was paid, vendor. Attach the bill via
the paper-clip icon. Deleting asks for a reason and keeps the record in the audit log.

## 8. Inventory and purchases
- **Products**: add paper, toner, ink, stationery with SKU, unit, opening stock, reorder level, purchase cost
  and selling price. Products marked "can be sold" appear in the POS.
- Open a product to see every stock movement. **Record stock change** for consumption, wastage or a count
  correction (reason required). Stock is never changed silently.
- **Purchases → New purchase**: choose the supplier, add products with quantity and unit cost, optionally pay
  now. Posting adds the items to stock and updates the product cost. Supplier balances are tracked; pay
  later from the purchase page. Cancelling reverses the stock (payments must be reversed first).
- **Suppliers**: contact details and dues.

## 9. Reports
**Accounts → Reports**: daily cashbook, sales, payments, expenses, purchases, customer dues, supplier dues,
inventory valuation and profit & loss estimate. Pick a period and export to CSV, Excel or PDF.
Profit is an *estimate*: sales net of tax − product cost − expenses. It does not include consumables used
for services, supplier dues, owner drawings or depreciation.

## 10. Operator Tools
**Help & tools → Operator Tools** (Ctrl+K also finds each tool by name). Every tool except the two calculators
works entirely inside the browser: customer files are never uploaded, stored or logged.

- **Photo Print Studio**: passport, 2×2 inch and custom photos packed on exact A4 sheets; print at 100% size.
- **Document & ID Card Print**: straighten a phone photo of a document or ID card, enhance it and arrange copies on A4.
- **Image Toolkit**: resize, crop, convert and compress photos or signatures to a portal's pixel/KB rules.
- **PDF Toolkit**: merge PDFs and images, pick pages, rotate, reorder, split.
- **PDF Compressor**: shrink a scan or form under a portal upload limit (100 KB, 200 KB, 500 KB, 1 MB or custom).
  Choose the limit, optionally black & white, press *Compress* and download. Pages become images, so use it after
  the final edit. Password-protected PDFs must be unlocked by the customer first.
- **QR & Barcode Studio**: QR codes (UPI, Wi-Fi, WhatsApp, vCard), validated barcodes, A4 label sheets.
- **Print cost calculator**: the administrator creates cost profiles (paper per sheet, ink/toner, maintenance,
  other per page); enter pages, copies, sides and the intended charge to see cost and margin. Estimate only.
- **Cash drawer counter**: at closing or shift handover, enter how many of each note and coin are in the drawer.
  Users with the Reports permission also see what *should* be there for that day (opening float + cash receipts −
  cash expenses − cash supplier payments from the cashbook) and the excess or shortage. *Print slip* prints a
  narrow signed slip for the owner. Nothing is saved; the cashbook stays the record.
- **Age & date calculator**: age as on a date (with the next voter qualifying date one tap away), days between
  dates, add or subtract years/months/days for expiry dates, and the latest date of birth for a minimum age.
- **Rate card**: every price in one searchable list with a printable A4 card.

## 11. Website and enquiries
The public website shows the services, contact details, opening hours and map link from **Business details**
and the text from **Website content**. Visitor messages arrive under **Website → Enquiries**; open one to
call or WhatsApp the person and mark it contacted or closed.

## 12. Administrator settings
- **Business details**: name, phone, email, address, GSTIN, map link, opening hours, logo.
- **Billing & tax**: number prefixes, receipt width (58/80 mm), default print format, footer, terms, tax.
- **Services & prices**: categories, services and price variants. All prices are yours; nothing is preset.
- **Lists & categories**: payment methods, expense categories, product categories, units.
- **Documents & backups**: attachment size limit, retention period, run or view database backups.
- **Audit log**: who changed what and when.
- **Users**: create operators, tick the modules they may use, deactivate accounts, reset passwords.

## 13. Daily routine (suggested)
Morning: check the dashboard and pending jobs. During the day: bill every sale, record every expense and
payment immediately. Evening: open **Reports → Daily cashbook**, compare cash in the drawer and UPI app with
the receipts shown, then check backups ran (Documents & backups).

## 14. Desktop data and internet
In the temporary desktop mode, daily work runs without internet and data stays on the main cafe PC under
`%APPDATA%\khadavli-digital-hub`. Use only one PC as the source of truth because this mode does not sync or
merge data. In **Configuration → Documents & backups**, check that backups are being created and regularly
copy the entire AppData folder to an external drive. Uploaded documents are private and are deleted after the
configured retention period, if one is set.

## 15. Scan & Print (customers print from their phone)

1. Admin: **Settings → Scan & Print** → switch on *Accept customer uploads* and paste the Razorpay **Key ID**, **Key
   Secret** and **Webhook Secret** (from the Razorpay dashboard; test keys first, live keys when the shop account is
   approved). Press *Test keys*. Set per-page prices for *Black & white printing* and *Colour printing* (unit: page)
   in Services & prices. Switch on *Pay at the counter* only if you also want to accept cash for uploads.
2. Print the poster from **Scan & Print → Shop QR & rates** and keep it on the counter.
3. The customer scans, uploads, **pays on their phone** (UPI, card, net banking) and shows you the **order number**.
4. In **Scan & Print** the order appears within seconds as *Awaiting online payment* and switches to
   *Paid · print now* on its own. A paid bill with an "Online (Razorpay)" receipt is created automatically. If a
   customer says they paid but the card still waits, press **Check payment**. Online orders can never be marked
   paid by hand; counter orders (if enabled) use **Received ₹x** as before.
5. **Shop printer paired?** Paid documents print by themselves; the card shows *Printing automatically* and then
   *Printer reports printed*. Just hand over against the order number. If the card says *Automatic print failed*
   (printer offline, out of paper…), fix the printer and press **Send to printer again**, or **Print manually**.
   If it says *Outcome unknown · check the printer*, look at the output tray and the Windows print queue, then press
   **It printed** or **Print again**. Nothing is ever charged twice.
   **No shop printer paired?** Press **Print now → Open print file**, print with the settings shown, then
   **Printed OK**. Use **Failed** if the printer jammed; the customer does not pay again.
6. Cannot print at all? Press **Refund** on a paid online order (reason required): the money goes back through
   Razorpay in a few working days and the bill is cancelled. Files disappear after 24 hours.
7. *Test mode* (amber badge) means the Razorpay test keys are in use: customers see a notice and no real money moves.
8. **Installing KDH Desktop on the shop PC (admin, once):** Settings → Scan & Print → *Shop printer* → name the PC →
   *Create setup command* → *Copy*. On the shop PC open Windows PowerShell (Start → type PowerShell), paste, Enter.
   Wait for "Done" (first time it may download the .NET runtime and Microsoft's WebView2; a Windows permission
   prompt for WebView2 is normal). In the printer wizard pick the black & white printer → *Print test page* → *Yes,
   it printed correctly*; repeat or skip for colour. KDH Desktop then opens on the login page. Back in Settings press
   **Turn on automatic printing**. Use **Revoke** (reason required) if the PC is replaced or lost.
9. **Using KDH Desktop:** open it from the Start menu or desktop shortcut "KDH Desktop". It shows the same KDH as the
   browser, with the printer helper running in the background. Closing the window only hides it; the tray icon stays
   (green = ready, blue = printing, red = printer problem, grey = paused). Right-click it for *Open KDH Desktop*,
   *Printer setup wizard*, *Pause automatic printing* or *Exit* (Exit stops automatic printing until the next start).
   Links to other websites (government portals from Service Help, Razorpay) open in your normal browser. If the
   window says *Cannot reach KDH*, check the Internet and press *Try again*; queued print jobs continue by
   themselves once the connection is back. The pairing code is single-use and expires after 20 minutes; if it ran
   out before you pasted it, create a new one.

## 16. Rate card

**Rate card** (sidebar → Help & tools, or Ctrl+K → "rate") lists every active service and variant with its price,
searchable, read-only. Services without a configured price show *Price at counter*. **Print A4 card** prints a
counter copy. Prices are edited only in Settings → Services & prices. To publish prices on the public website,
switch on *Show prices on the Services page* in Settings → Website content (off by default).
