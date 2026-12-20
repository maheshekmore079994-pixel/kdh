# Scan & Print — customer self-service and shop printing

## Goal

Replace the WhatsApp/operator document preparation workflow, not just the delivery channel.
Normal operation: customer scans one permanent QR, prepares documents, approves A4 previews, submits and pays; operator verifies actual receipt once; the shop printer automatically processes the paid job. Handing over the print is the only routine remaining physical task. Manual printing is an exception, not a second normal workflow. No payment gateway yet.

## Customer preparation

- One order, multiple PDF/JPG/PNG files; add, reorder, remove, preview each file and select PDF pages. Rotate in 90-degree increments and crop both images and individual PDF pages. Provide undo/reset, A4 fit (default, never clip), portrait/landscape, and copies plus B&W/colour per item. Exact currency total and printed page count visible before payment.
- Reuse and test existing document/PDF toolkit code where appropriate; do not require customer login or send data to third-party tools. Modal/page thumbnails work on Android and iOS, not a new tab or reliance on mobile native PDF embedding.
- Generate immutable, sanitized, A4 print-ready PDF artifacts grouped by print settings. Render preview from those same artifacts; do not send editable source to a printer. Server validates actual page count, limits, dimensions, print modes, and prices from service master, not browser-supplied amount. Bind the final server quote and artifacts to the order. Confirm preview before accepting payment; changes invalidate quote. Start with 10 files, 10 MB/file, 30 MB aggregate, 200 source pages and 500 total impressions (confirm limits with actual shop resources and configure upload limits). Encrypted/unsupported/corrupt documents fail safely.
- Support existing Phase 1 orders without data migration loss. Drafts and all source/derived artifacts remain private, have bounded lifetime, and are pruned; no originals or previews in web public folders, browser persistence, logs or backups. Clear local print copies and temporary files.

## Operator and device workflow

- Separate orders queue and printable QR setup. QR is the stable public upload URL, with KDH emblem adjacent so no finder/data modules are covered. Do not print changing price on permanent sign. Test printed QR on multiple Android/iOS phones at shop.
- Active orders update without full reload; filter awaiting payment, sent to printer, exception, and history. Display connection/heartbeat status. Optional preview modal; no routine claim/download/print dialog. Cash or verified actual UPI receipt and unique reference; authorized Billing operator only.
- AWS cannot address a shop USB printer directly. A dedicated, outbound-only shop-PC agent is recommended. Validate the actual printer, its installed Windows driver, and its colour capability. A pinned and tested print engine such as SumatraPDF can send PDF to a named Windows printer with explicit A4, simplex, copies and colour options. Browser print opens a dialog and is not unattended printing. Avoid disabling browser security or opening an inbound printer/network port.
- Agent enrolled by admin; scoped device identity with revocation/rotation, secret storage under restricted local account. HTTPS only; no broad user password, no arbitrary remote commands or paths. Allowlisted local printer and fixed typed print settings. Device can only claim/download authorized, unexpired, paid jobs assigned to its shop. Separate stored attempt ID from order payment. Auto printing disabled until configured and proven; do not silently switch existing manual jobs to automatic.
- Transactional payment confirmation persists payment and makes the print job eligible atomically. Future gateway webhook can establish the same paid transition after verification and idempotency checks, without changing the printer protocol.
- Agent claims atomically with an attempt ID. Server issues scoped file access and content digest; agent verifies digest and stores a durable attempt journal before any spool submission. Duplicate polls/requests never trigger duplicate output. Distinguish claimed, submitted to spooler, complete when supported by evidence, failure before submission, and ambiguous outcome. Printer offline/paper jam must surface as an exception. A successful print engine exit alone must not be described as physical delivery.
- On interruption after possible spool submission, never blindly dispatch again: surface unknown outcome and require explicit retry after operator checks paper/queue. Retrying never charges again. An operator fallback cannot race an active agent attempt. No file access after expiry. Keep independent payment and print states. No automatic refund assumption.

## Acceptance gates

1. Customer selects mixed files; rotates/crops/reorders, selects PDF pages, sets copies and approves A4 preview. Output matches preview and correct master-price total; corrupt inputs and price tampering rejected.
2. One click confirms cash/verified UPI and job appears on real Windows printer without an operator print dialog, download or claim click. Verify B&W and colour pages, mixed files, selected ranges, copies, A4 orientation and margins. No uncontrolled use of default printer.
3. A second device/duplicate click, double poll, restart before/after spool submission, duplicate UPI reference, unpaid order, expired order, expired token, revoked device, unauthorized user, printer offline and jam all tested. Paid order never charges twice; ambiguous output is not retried automatically.
4. QR stays constant across app releases; branded print sign scans from actual printed A4. Operator list retains scroll and previews open in-place; mobile customer flow tested on Android and iOS.
5. Private document and agent spool cleanup and 24-hour expiry verified with scheduler; confirm backup excludes customer content. No gateway, no production rollout until CI and actual shop printer tests pass.

Implementation sequence: first UI separation and non-navigating actions; next a proper customer draft/preview/finalization pipeline; then paired print agent with durable attempts and simulator tests, followed by real shop hardware test. These are acceptance requirements, not claims of implementation.

## Guest identification and printer routing

Each order has its existing unique order number and private status token. An optional first name/nickname is a self-declared pickup label, not verified identity. The server generates a random 12-hex-character guest reference in the existing Laravel browser session and reuses it for orders submitted within 24 hours; it is not an authentication credential and must never authorize lookup or download. A fresh browser/session may get a different reference, and a shared browser may group different people. No extra persistent tracking cookie, IP capture, device fingerprint, Aadhaar, phone or email is required. The ordinary server/security logs and session lifecycle are separate. Guest labels are hidden from expired orders and cleared by the document prune command; payment/order audit data is retained under the existing policy. Customer should show the exact order number and status screen at collection. Do not rely on the guest code alone.

Shop printer inventory (reported 20 Dec 2026):
- Candidate B&W queue: `HP Laser MFP 300` on USB002, matching HP driver; verify with actual A4 test and choose this exact queue only. A second HP WSD queue is visible; avoid dual dispatch.
- Epson TM-T82 Receipt queues are thermal receipt printers, not A4 colour. The user now confirms the colour model is Epson EcoTank L3350; its exact Windows queue/driver is not yet verified. Keep automatic colour routing disabled until installed/confirmed and a physical colour test passes.
- The agent must map B&W and colour to explicit locally configured, tested Windows queues; reject missing, offline, virtual, receipt or mismatched queues in customer mode, never fall back to default or silently print colour as monochrome. Manual workflow remains available until verified separately.

## Print agent implementation handoff

Use [PRINT_AGENT.md](PRINT_AGENT.md) and the versioned [OpenAPI simulator draft](print-agent-v1.openapi.json). These refine this acceptance specification with precise idempotency, pre-submission authorization, printer evidence and recovery semantics. The API is not live. NativePHP desktop shell remains unchanged. The separate Windows agent and Laravel backend must both conform to this draft before integration.

The Windows agent is intended to evolve into the full KDH Desktop application using the shared Laravel web UI; see [KDH_DESKTOP.md](KDH_DESKTOP.md). The v1 print protocol stays separate from normal web user sessions.
