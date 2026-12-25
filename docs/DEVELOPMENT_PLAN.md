# Development Plan & Progress

Legend: ☐ pending · ◐ in progress · ☑ done. Keep this file current.

## Milestone 1 — Inspection, knowledge, architecture, installation
- ☑ Environment inspected (PHP/Composer/MySQL absent; Node 21) and toolchain installed (PHP 8.4, Composer 2.11, Node 26)
- ☑ Laravel 13 + Livewire starter kit scaffolded; registration/passkeys/email-verification removed; 29 kit tests pass
- ☑ Packages: dompdf, openspout, spatie/laravel-backup
- ☑ CLAUDE.md, .claude/rules, docs/* created
- ☑ Brand assets copied to public/images/brand

## Milestone 2 — Auth, roles, dashboard, settings, core DB
- ☑ Core migrations (all tables in DATABASE_SCHEMA.md)
- ☑ Enums, models, factories
- ☑ Roles/permissions Gates + user management UI
- ☑ Settings service + Configuration UI (business, billing & tax, website, documents & backups, catalogue, lists, audit log)
- ☑ `kdh:install` command (admin user + config seed)
- ☑ Branded layout, sidebar navigation
- ☑ Dashboard with real aggregates

## Milestone 3 — Customers, catalogue, POS, invoices, payments
- ☑ Customers CRUD + duplicate detection + history + picker
- ☑ Service categories/services/variants CRUD
- ☑ POS billing component, InvoiceService, NumberingService
- ☑ Payments (full/partial), reversal
- ☑ Invoice list/detail, A4 + 80mm receipt print, PDF, payment receipt
- ☑ Tests: billing, rounding, partial payments, dues, cancellation, stock

## Milestone 4 — Jobs, expenses, purchases, inventory
- ☑ Jobs CRUD, status workflow, history, job receipt (HTML+PDF), billing from job, advances
- ☑ Expenses + categories + attachments + reasoned delete
- ☑ Suppliers, purchases, posting, cancellation, supplier payments + reversal
- ☑ Products, stock movements, manual adjustments, low stock, integrity check
- ☑ Documents (private uploads, authorised download, retention prune)
- ☑ Tests

## Milestone 5 — Accounts, reports, printing, exports
- ☑ Cashbook, sales/payments/expense/purchase registers, customer & supplier dues, valuation, P&L estimate
- ☑ CSV/XLSX/PDF exports (shared ReportBuilder)
- ☑ Print cost calculator with admin cost profiles
- ☑ Tests for report calculations

## Milestone 6 — Public website & enquiries
- ☑ Pages: Home, About, Services, Contact, Privacy, Terms; SEO meta, JSON-LD, sitemap
- ☑ Enquiry form (throttled, honeypot) + admin enquiry management
- ☑ Website content settings

## Milestone 7 — Security review, tests, backups, deployment prep
- ☑ Audit log viewer, documents:prune, stock:verify, scheduled backups
- ☑ Security checklist (see DEPLOYMENT.md)
- ☑ DEPLOYMENT.md, USER_MANUAL.md
- ☑ Automated release QA (2026-12-07): Pint, PHPStan level 7, 80 tests / 373 assertions, production asset build, clean Composer/npm production audits; public pages and 22 authenticated module pages previously smoke-tested
- ◐ Visual/browser interaction QA by the owner (automated rendering and HTTP smoke checks pass; final printer and shop-floor walkthrough still required)

## Milestone 8 — NativePHP Windows packaging
- ☑ nativephp/desktop 2.4 installed; `native:install --force` completed (Electron + PHP 8.4 runtime cached in nativephp/binaries)
- ☑ config/nativephp.php hardened (DB_*/MAIL_* stripped, updater disabled without a release channel, prebuild = npm run build); blank KDH_SERVER_URL runs local SQLite and a configured URL opens hosted mode
- ☑ Windows installer v1.0.1 built on 2026-11-28 for the temporary single-PC cafe deployment (`nativephp/electron/dist/Khadavli Digital Hub-1.0.1-setup.exe`)
- ◐ Final installed-app visual, receipt-printer and shop-floor walkthrough (Windows UI automation was unavailable during build verification)

## Issues / notes
- Node 21 was too old for the frontend toolchain; local development uses Node 26 and production requires Node 22.12+ for Vite 8.
- Vite Plus was replaced with standard Vite 8.4.1 on 2026-12-07 after its build CLI received high-severity advisories; npm audit is clean.
- `composer lint`/pint from cmd needs PHP on the Windows PATH (added to user PATH).
- Static-analysis debt inherited at takeover (393 PHPStan findings) was resolved on 2026-11-28; `composer test` now passes the complete CI gate.
- CSC wording and the old CSC-tagline logo were removed from active UI/defaults on 2026-11-28 pending an independent licence.

## Phase 2 — Shop-floor improvements (planned 2026-11-22)
- ☑ First-run setup page (`/setup`) for fresh installs, including the desktop app
- ☑ Dev server moved to port 8010 (`SERVER_PORT`), code pushed to github.com/maheshekmore079994-pixel/kdh
- ☑ Operator rate card (Phase 3 item 6): read-only, searchable price list of all services and variants for operators, plus a printable/QR rate card for the counter
- ☑ Service portal directory (Service Help guides + "Open official portal" on jobs, Phase 3 item 5): official portal URL, required documents checklist and notes per service; "Open portal" button on jobs (opens the official site in the browser, operator still submits manually)
- ☑ Customer document checklist per job (Phase 3 item 5) (received / returned) and a "documents returned to customer" step before delivery
- ☑ Quick customer lookup on POS by mobile (POS v2 "who is at the counter" panel, Phase 3 item 4) with last jobs and dues; WhatsApp "job ready" message link (opens WhatsApp, operator sends)
- ☑ Desktop-to-hosted migration (`kdh:export` / `kdh:import`, Phase 3 item 9): export local desktop data and import into the hosted MySQL once hosting is back
- ◐ Hosting: deployed to kdh.trimoragroup.com (docs/AWS_SAME_HOST_DEPLOYMENT.md); desktop rebuild with KDH_SERVER_URL still pending the owner's go-ahead

## Phase 3 — Counter v2: new UI/UX, streamlined shop flows, Scan & Print completion (started 2026-12-24)
Audit findings that drive this phase: the live site (kdh.trimoragroup.com) already serves Scan & Print from main,
but Scan & Print payments never reach invoices/receipts/cashbook (breaks rule 6/7); the QR & Barcode Studio and the
Scan & Print self-service UX branches were finished but never merged; Phase 2 shop-floor items are still open; the
operator UI is the stock starter-kit look with no global search, no live counters and hidden customer lookup.
Delivery order (one item at a time, tests after each):
1. ☑ Integrate pending branches into `feature/counter-v2` (QR & Barcode Studio, Scan & Print self-service UX, CI bump)
2. ☑ Design system + shell: brand theme (gold accent, ink sidebar, paper surfaces, typography), grouped sidebar with
   live counters (open jobs, Scan & Print waiting, new enquiries), global command palette (Ctrl+K: mobile → customer
   with dues/last jobs, job/invoice numbers, pages), branded login; remove unused starter header layout
3. ☑ Dashboard v2: counter strip, "Needs attention" queue (overdue jobs, ready for pickup, Scan & Print awaiting
   payment/printing, low stock, new enquiries), quick actions, recent activity
4. ☑ POS v2: customer lookup first-class (dues + last jobs), big always-visible total, payment mode, keyboard
   shortcuts, WhatsApp bill share after save
5. ☑ Jobs v2: board view (Pending / In progress / Ready / Delivered today) + list, customer document checklist
   (received / returned) with a "documents returned" check before delivery (warns, never blocks), WhatsApp
   "job ready" message, "Open official portal" from the linked Service Help guide
6. ☑ Rate card: `/app/rate-card` searchable read-only price list + printable A4 counter card; website prices optional
   (setting, default off)
7. ☑ Scan & Print completion: admin settings (enable, UPI ID) instead of env-only, Livewire operator queue with live
   polling/filters/preview/inline actions, in-app QR poster, branded mobile-first customer flow with live price
   estimate, accounting integration (payment confirmation creates a paid walk-in invoice + receipt so cashbook and
   reports include it), dashboard/sidebar counters, website CTA. Print-agent server endpoints remain
   "Not yet available" until the shop hardware test (docs/PRINT_AGENT.md)
8. ☑ Module polish pass: invoices, payments, customers (WhatsApp/call), expenses (attach bill right after saving),
   inventory, purchases, reports, settings hub, tools index (calculator moved under Tools, placeholders tidied)
9. ☑ Desktop → hosted data migration: `kdh:export` / `kdh:import` commands + runbook
10. ☑ QA + release — 2026-12-24: PHPUnit 159 tests / 1071 assertions, Pint, PHPStan, Node unit tests, Scan & Print
    and Document Studio browser smokes (headless Chrome), screenshots of all 47 parameterless pages at desktop +
    mobile widths (no browser errors), docs updated, merged to main, pushed and deployed to kdh.trimoragroup.com
    (DB backup taken first; migrations 2026_12_20_000002…2026_12_24_000002 applied; /up, /, /scan-print,
    /scan-print/editor, /login all 200; Poppler and cron present). Still open: desktop rebuild with
    `KDH_SERVER_URL` when the owner confirms; owner to enter real print rates and the shop UPI ID in Settings

## Phase 4 — Online payment, automatic printing, knowledge & tools (started 2026-12-25)
1. ☑ Razorpay online payment for Scan & Print (D-25/D-26): Orders API + Checkout + webhook + reconcile + refunds,
   counter payment optional, keys encrypted in Settings (test keys now, live keys later without a deploy)
2. ☑ Print agent server + zero-touch setup (D-27): device API `/api/print-agent/v1` per the OpenAPI contract
   (pairing codes, bearer devices, idempotent claims, serial dispatch, begin/evidence state machine, operator
   resolution, stale-claim release), Settings → Shop printer panel (pair / automatic on-off / revoke), queue shows
   automatic states, one-line PowerShell installer served by the app (runtime + agent package + pinned SumatraPDF),
   agent 0.2.0 with `setup` command and first-run printer wizard, quick upload now produces an A4 artifact in the
   browser so it is agent-printable. 12 feature tests + 75 agent tests. Still open: physical shop printer test.
3. ☑ Service Help: 23 more curated guides (PAN/UTIITSL, Aadhaar update, Passport Seva, Sarathi, Vahan, EPFO, Form 8,
   Udyam, Aaple Sarkar certificates, Maharashtra police clearance, e-Gazette, IGR leave & licence, caste validity,
   ration card, PM-KISAN, Jeevan Pramaan, CRS birth/death, NSP, ITR, MSEDCL, DigiLocker, Gumasta, PM Vishwakarma);
   portals re-fetched 2026-12-25, 5 seeded as *Needs review* because their servers could not be reached; fees only
   where an official page prints them. Run `php artisan db:seed --class=ServiceGuideSeeder --force` on production.
4. ☑ Operator Tools: audit + tests for PDF Toolkit and Print cost calculator (permission, money rounding, audit);
   three new tools: **PDF Compressor** (pdf.js render → JPEG → pdf-lib, bisection on quality per DPI step, target
   presets for portal limits, grayscale), **Cash drawer counter** (denomination tally, expected cash from the
   day's cashbook for Reports users, printable slip, records nothing), **Age & date calculator** (age as on, days
   between, add/subtract, minimum-age cut-off, ECI qualifying dates). Node unit tests + feature tests; tools index
   and command palette updated; manual §10 rewritten.
5. ☑ QA + release — 2026-12-25: PHPUnit 193 tests / 1,4xx assertions, Pint, PHPStan, Node unit tests (incl. new
   pdf-compressor and date-tools suites), PDF Compressor browser smoke (headless Chrome), screenshots of Settings →
   Scan & Print, queue, Service Help and the new tools; docs updated; merged to main and deployed to
   kdh.trimoragroup.com (DB backup first; migration 2026_12_26_000001 + gateway migrations; ServiceGuideSeeder run).
   **Owner actions after this release:** paste the Razorpay *test* key pair + webhook secret in Settings → Scan &
   Print and register the webhook URL shown there; pair the shop PC from Settings → Scan & Print → Shop printer
   (one PowerShell command), run the printer wizard, then press *Turn on automatic printing*; review the five Service
   Help guides marked *Needs review*. Still open: physical shop printer test.
6. ☑ KDH Desktop shell (D-28) — 2026-12-25: agent 0.3.0 adds a WebView2 window with the hosted KDH app
   (`NavigationPolicy` + `DesktopForm`, 94 agent tests), tray "Open KDH Desktop", single-instance hand-off; installer
   now also installs WebView2 when missing and creates "KDH Desktop" shortcuts; manifest serves 0.3.0. The pairing
   command is unchanged. Replaces the "desktop rebuild with KDH_SERVER_URL" item: the NativePHP shell stays parked.
   Still open: run the one-line setup on the shop PC, physical print test, hardware evidence (KDH_DESKTOP.md phases 4–5).
