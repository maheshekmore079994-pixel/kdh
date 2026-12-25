# KDH Desktop — product direction and print-agent integration

Status (25 Dec 2026): **phase 2 shell implemented** in `kdh-print-agent` 0.3.0 (D-28) and phase 3 done on the Laravel side (D-27). Phases 4–5 (shop hardware evidence, production sign-off) are still open. Details at the end of this file.

Decision (20 Dec 2026): the Windows print agent is the first native capability of **KDH Desktop**, not a competing application or a print-only product. Eventually the shop operator should be able to use every authorized KDH web feature from one installed Windows application. Do not implement those features a second time.

## Architecture

- Laravel at https://kdh.trimoragroup.com remains the single source of truth for orders, prices, users, permissions, billing, reports, inventory, settings, audit and private files. Website and desktop use the same account, database, routes and release of business logic. Mobile customer QR flow stays public on HTTPS; no customer desktop installation.
- Preserve the .NET 10 print agent Core, durable journal, strict printer mapping, device credentials, simulator, tests and unattended worker intact. Its v1 wire contract remains [print-agent-v1.openapi.json](print-agent-v1.openapi.json); don't change it to introduce desktop features.
- Add a desktop UI shell in the existing separate Windows solution, preferably a WinForms WebView2 window embedding the authenticated KDH website at `/app/dashboard`. One product/installer, existing agent starts on opt-in Windows login; tray menu opens KDH Desktop, Printer settings, Print status, Pause/Resume, Exit. Closing the main window does not terminate the worker; explicit Exit does. Avoid a second independent agent process, server or SQLite business database. Browser use is still supported. If the agent and UI become distinct processes later, keep exactly one worker and one journal per enrolled device.
- Use a separate persistent WebView2 profile for the desktop's normal web session and preserve ordinary Laravel authentication, logout, CSRF and role checks. The device token in DPAPI-protected agent storage is **not** a web user credential, never injected into WebView2, cookies, JavaScript, DOM, logs or external browser. Do not auto-login as admin. Clear appropriate web session data on logout/account switch while preserving only the separate authorized device registration. Don't share the browser profile by default.
- Online-first: desktop functionality requires Internet/Laravel. If unavailable show a clear connection screen/retry, keep the tray/status/journal available and never fabricate orders, payments or stock changes. Offline synchronization (including migration/reconciliation from the independent old NativePHP shell) is a separate future project requiring explicit data conflict, accounting and recovery design.
- Keep the existing local NativePHP/Electron shell and its offline data untouched. No destructive migration or uninstall. Decide any replacement only after export/reconciliation, backup and explicit acceptance.
- WebView2 is a presentation host, not a privileged remote control bridge. Initial shell exposes no host objects or native JS bridge; restrict top-level and frame navigation to exact approved HTTPS origin, block untrusted schemes/host changes/cert errors, open approved external HTTPS links in the user's default browser after validation, do not allow arbitrary file://, javascript:, localhost or downloads to auto-execute. Use normal browser upload/download interactions, safe names and explicit user choice for downloads. For future native operations, use narrow versioned, typed, origin-checked interfaces with user authorization; never allow arbitrary shell commands, paths, local file reads or arbitrary-print messages. Device API remains an outbound authenticated channel, not accessible to web pages.
- Native modules can expand later (receipt/counter printing, supported scanning, label printing, barcode devices, local document operations) only where useful and with their own tested authorization and privacy boundary. Do not conflate Scan & Print's QR-upload feature with hardware scanning. Do not expose general printing to untrusted web content.
- Distribute the supported .NET runtime and WebView2 Evergreen Runtime responsibly; check shop OS edition/build/architecture. Windows 10 22H2 ordinary support ended 14 Oct 2025 and ESU does not by itself establish .NET 10 runtime support. Prefer supported Windows 11 for production, verify actual OS/runtime compatibility. Only install tested builds with least privilege; use versioned checksums/release evidence and signed installers when possible. Never bypass Windows security.

## Feature parity acceptance

The desktop shell must render the existing authenticated web application, not an approximation. Validate all routes currently registered in routes/app.php, routes/app-modules.php and account settings, plus any subsequently merged modules. At minimum:

| Web feature | Desktop acceptance |
| --- | --- |
| Dashboard and service help | Same data and search, same role restrictions |
| POS, invoices, payments and receipt/PDF export | Same records/pricing/tax and permissions; normal downloads/printing; no duplicate charge |
| Jobs, Scan & Print, permanent QR and order status | Same live queue; native agent consumes only approved paid artifacts; no duplicate jobs |
| Customers, expenses | Same create/edit/list behaviour and server validations |
| Catalogue/services/prices, categories | Same master rates; no hardcoded desktop rates |
| Products, stock movements, purchases, suppliers | Same inventory transactions and reporting |
| Accounts, reports, export, print calculator | Same totals, dates, file exports |
| Tools: photo studio, document/ID studio, image toolkit, PDF toolkit, QR/barcode when available on web | Same web tools, local browser processing/privacy as applicable; uploads, preview, export and print actions verified |
| Website enquiries/content, business details, billing/tax, documents/backups, audit, users | Same capabilities per Gate, no privilege elevation |
| Account profile, appearance, security, login/logout | Same sessions and permission enforcement, safe account switch |

Verify operator and admin, denied modules, web and desktop seeing identical records, downloads/uploads, dialogs, keyboard shortcuts, Livewire navigation, back/reload, network loss/recovery, session expiry, closing/reopening the main window during active jobs and multiple-instance protection. Verify no user session leaking across accounts, no agent secret or file access from embedded pages, no navigation to malicious origins, no automatic duplicate printing or payment. Test UI at shop screen resolution and on representative supported Windows.

Rollout phases:
1. Keep existing local agent baseline and obtain reviewable private GitHub repository, pinned contract checksum, build/test output. Do not rename/rewrite repository history or remove current agent functionality just to change product branding.
2. Add the KDH Desktop shell (web feature parity through shared website) in the existing Windows solution; keep it optional/non-production while printer hardware/API work proceeds. Do not create a new backend or a separate duplicate application. Use a staging/local URL for integration tests.
3. Laravel implements immutable multi-file A4 finalization, pricing/quote, paired device endpoints, persisted attempts, operator exception/retry resolution and tests. No live automatic dispatch before completion.
4. Test existing HP Laser MFP 300 USB queue and Epson EcoTank L3350 (driver/queue still unverified); run simulator and real hardware, verify evidence/ambiguity, then staged real integration. Do not mark the desktop as production-ready just because local tests pass.
5. Production activation only with supported OS, reviewed agent source, CI, full feature-parity acceptance, actual hardware print evidence, privacy checks, rollback/disable path and explicit operator/admin approval.

## Implementation (25 Dec 2026, agent 0.3.0)

- `KdhPrintAgent.Core/Desktop/NavigationPolicy.cs` (pure, 19 xUnit tests): origin = scheme+host+port of the configured
  server; `StartUrl` = `/app/dashboard`; top-level navigation and new-window requests on the same https origin are
  loaded, any other **https** URL (government portals linked from Service Help, Razorpay dashboard…) opens in the
  default browser, everything else (http, file:, javascript:, data:, custom schemes, unparsable) is blocked. Frames may
  be same-origin or https. http is accepted only for loopback in simulator mode (local dev server).
- `KdhPrintAgent.Agent/DesktopForm.cs`: WinForms window "KDH Desktop" hosting WebView2 with its own user-data folder
  `%LOCALAPPDATA%\KdhPrintAgent\webview`; `AreHostObjectsAllowed`, `IsWebMessageEnabled`, `AreDevToolsEnabled`,
  password autosave and autofill are off; `ServerCertificateErrorDetected` → cancel; failed navigation → "Cannot reach
  KDH" panel with *Try again* / *Open in browser instead*; missing runtime → notice with Microsoft's download link.
  No JS bridge exists, so the DPAPI device credential cannot reach the page. Closing hides the window; tray → Exit quits.
- Tray: "Open KDH Desktop" (bold, first item, double-click); the window opens on manual launch, not on the
  `--minimized` Windows-login start; on first install the printer wizard comes first and the window follows it.
  A second launch signals the running instance (named event) instead of starting twice.
- Installer (`resources/print-agent/setup.ps1.stub`): installs the WebView2 Evergreen runtime when the registry
  (`EdgeUpdate\Clients\{F3017226-…}` HKLM/WOW6432Node/HKCU) has none, after checking the bootstrapper's Microsoft
  Authenticode signature; creates Start-menu and desktop shortcuts "KDH Desktop". Package served by the KDH server is
  framework-dependent (~2 MB); .NET Desktop Runtime and WebView2 are installed by the script when missing.
- Verified on the dev PC against a local dev server (login page rendered in the window, second launch handed off and
  exited 0, data dir left untouched). Not yet run on the shop PC; the old NativePHP shell is unchanged.

## Local agent report (not independently verified)

User supplied Claude Code report: local F:/Mahesh/kdh-print-agent main commit 3eacf22f66ada43876f6fed6eb33d62be253f590, reported 70/70 xUnit tests and 51 MB self-contained output. This repo was not accessible through current GitHub connection when checked; a private remote and review access are needed to verify source/build. Reported virtual-only development printers, no real hardware pass, SumatraPDF separately installed/pinned; device API still unimplemented on Laravel side. Treat this as evidence to review, not production readiness.

Primary guidance: https://learn.microsoft.com/en-us/microsoft-edge/webview2/concepts/security ; https://learn.microsoft.com/en-us/microsoft-edge/webview2/concepts/distribution ; https://learn.microsoft.com/dotnet/core/install/windows .
