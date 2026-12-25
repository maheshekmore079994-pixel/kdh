# Architecture

## Stack
| Layer | Choice |
|---|---|
| Runtime | PHP 8.4, Laravel 13 |
| UI | Livewire 4 (class components), Flux UI free, Tailwind 4, Vite 8 |
| Auth | Laravel Fortify: login, password reset, 2FA (TOTP), password confirmation. No registration. |
| DB | MySQL 8 (production), SQLite (dev/tests) |
| PDF | barryvdh/laravel-dompdf |
| Spreadsheets | openspout/openspout (CSV/XLSX streaming) |
| Backups | spatie/laravel-backup |
| Desktop | **KDH Desktop** = `kdh-print-agent` (.NET 10 WinForms, WebView2 window on the hosted app + print worker, D-28). NativePHP Desktop 2.x (Electron) shell from Milestone 8 is parked, not shipped |

## Layout
```
app/
  Enums/            Role, Permission, InvoiceStatus, JobStatus, StockMovementType, PaymentMethodType, ...
  Models/           Eloquent models (fillable explicit, casts, relations, scopes)
  Services/         InvoiceService, PaymentService, StockService, PurchaseService, JobService,
                    ExpenseService, NumberingService, SettingsService, AuditService, ReportService,
                    DocumentService, PrintCostService
  Livewire/         One folder per module; thin components calling services
  Http/Controllers/ Print/PDF/export/download controllers, public website controllers
  Policies/         (Gates are used; policies only where ownership matters)
  Support/          money(), indian_number(), date helpers
resources/views/
  layouts/, components/, livewire/<module>/, print/, public/, pdf/
routes/
  web.php (public site + auth), app.php (authenticated business app under /app), settings.php
```

## Request flow
Livewire component → validates → calls Service inside `DB::transaction()` → Service writes models, stock
movements, audit rows → component toasts and refreshes. Controllers only for file responses (PDF, CSV, download)
and the public website.

## Authorisation
`App\Enums\Permission` lists module permissions. `AppServiceProvider` registers a Gate per permission:
admin → allowed; operator → allowed if the permission is in `users.permissions` (JSON array).
`Gate::before` short-circuits for admins. Components call `Gate::authorize()`.

## Web vs desktop strategy (initial release)
- Until hosting is ready, the NativePHP Windows build runs the packaged Laravel app locally with SQLite.
  Its database, uploads and backups live under `%APPDATA%\khadavli-digital-hub` and do not require internet.
- The temporary desktop database is the shop's single source of truth. Do not use several PCs independently;
  there is no multi-device sync or automatic merge.
- Once hosting is ready, export/migrate the desktop data to hosted Laravel + MySQL, then build the Windows app
  with `KDH_SERVER_URL` so it opens the hosted login. Hosted mode carries no server database credentials.
- Two-way offline/online sync remains a future phase (DECISIONS.md D-07); the temporary local mode is not sync.

## Settings
Key/value table (`settings`: group, key, value JSON). `SettingsService` caches the whole table and exposes
`setting('business.name')`. Groups: business, invoice, tax, website, documents, backup.

## Numbering
`number_sequences` (key, prefix, padding, next_number, reset_yearly, year). `NumberingService::next('invoice')`
locks the row (`lockForUpdate`) inside the caller's transaction and returns e.g. `INV-2026-00001`.

## Printing
Blade views in `resources/views/print/` rendered as HTML (browser print, A4 or 80 mm via CSS) and as PDF
through dompdf. Business details and logo come from settings.

## Files
`private` disk → `storage/app/private`. `DocumentController@download` authorises and streams.
`documents:prune` command deletes files past the configured retention.
