# QR & Barcode Studio dependencies

The production encoders are pinned local npm packages and are loaded only when the authenticated QR & Barcode Studio receives a valid payload. No CDN or remote encoding API is used.

| Package | Version | Purpose | Licence | npm unpacked size |
| --- | --- | --- | --- | ---: |
| `qrcode` | `1.5.4` | QR matrix and SVG generation | MIT | 135,364 bytes |
| `jsbarcode` | `3.12.3` | Code 128, Code 39, EAN-13 and EAN-8 SVG generation | MIT | 618,083 bytes |
| `@zxing/library` | `0.21.3` | Independent test-only decoding | MIT | 9,459,080 bytes |

The production build emits the two encoders together as a lazy chunk of approximately 88.2 kB (20.4 kB gzip). `@zxing/library` is a development dependency and is not imported by production application code.

The application fixes the foreground/background to black on white, retains encoder quiet zones, adds physical label padding, and never sends payload content to these package authors or any external service.
