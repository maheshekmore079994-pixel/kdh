# Issue #28 verification evidence

## Browser acceptance

- [1366 × 768 workspace](qr-barcode-studio-1366x768.png)
- [1920 × 1080 workspace](qr-barcode-studio-1920x1080.png)
- Compact three-panel desktop workspace, fixed output toolbar, responsive narrow layout, and distinct light/dark rendering verified in real headless Chrome.
- Wi-Fi escaping, live QR preview, explicit UPI payee verification, EAN-13 checksum generation/rejection, safe SVG/PNG downloads, page overflow, and print cleanup verified.
- Browser network capture confirmed that generation and export made no requests outside the local KDH origin.

## Independent decoding

`npm run test:qr-barcode` independently decodes generated QR, Code 128, Code 39, EAN-13 and EAN-8 fixtures with ZXing. ZXing is test-only and is not included in the production bundle.

## Physical print geometry

Chrome print-media measurements at 96 CSS px/in verified:

- Portrait A4: 210.0 × 297.0 mm
- Landscape A4: 297.0 × 210.0 mm
- Barcode labels: 50.0 × 25.0 mm
- Repeated labels remained inside page bounds with no overlap; overflow created additional pages.

Production build output keeps QR/JsBarcode encoding in a lazy-loaded chunk of approximately 88.2 kB (20.4 kB gzip). Physical printer and handheld-scanner validation remains a separate counter check as required by the issue.
