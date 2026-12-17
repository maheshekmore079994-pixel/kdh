# Issue #21 / PR #22 browser evidence

Captured from the real KDH Laravel application in headless Chrome 159 on Windows. The browser regression uses realistic, locally generated front/back JPEG cards and drives the application through the same file inputs, crop pointer events, controls and print DOM that an operator uses. No customer file is uploaded or persisted.

## Screenshots

| Viewport | Refined workspace | Precision crop dialog | Lower controls |
| --- | --- | --- | --- |
| 1366×768 | [Workspace](after-workspace-1366x768.png) | [Crop](after-crop-1366x768.png) | [Scrolled edit panel](after-adjustments-1366x768.png) |
| 1920×1080 | [Workspace](after-workspace-1920x1080.png) | [Crop](after-crop-1920x1080.png) | All controls visible in workspace |

The 1366×768 proof deliberately shows the compact panel scrolled to its bottom. The browser test verifies that the page itself does not scroll, the panel has accessible vertical scrolling and the last adjustment control is inside the visible panel bounds. The crop proofs show every corner and edge handle with at least 20 CSS px of safe workspace clearance in **Fit** mode.

## Measured browser results

| Measurement | 1366×768 | 1920×1080 |
| --- | ---: | ---: |
| Load both source images and initial previews | 560 ms | 558 ms |
| Crop pointer frames sampled | 13 | 13 |
| Maximum JavaScript work in one drag frame | 0.9 ms | 1.4 ms |
| Total JavaScript work across the drag | 6.0 ms | 5.9 ms |
| Full-resolution preview runs | 5 | 5 |
| Total full-resolution preview work | 728.4 ms | 3739.3 ms |
| Canvas resizes during pointer movement | 0 | 0 |

The crop interaction measurements are the relevant responsiveness signal: pointer work stays below 1.5 ms per sampled frame and does not resize the canvas during movement. Full-resolution preview generation is asynchronous and varies with machine load; these measurements are observations from these runs, not a frame-rate guarantee or a performance ceiling for every customer image/device.

## Actual PDF verification

- [Browser-generated A4 PDF](document-id-card-print-a4.pdf)
- [PDF rendered at 300 DPI](document-id-card-print-a4-300dpi.png)

The regression calls Chrome's `Page.printToPDF` with CSS page sizing enabled; it does not stub the PDF. It also verifies the print DOM before capture so the only visible direct child is the print root (no navigation or editor chrome).

| Check | Evidence |
| --- | --- |
| Pages | 1 |
| Page box | 594.96×841.92 pt; Poppler identifies A4 (209.889×297.011 mm) |
| Browser print DOM | 210×297 mm A4; two placements measured at 85.597×54.000 mm |
| Embedded output | 2 raster images, each 1011×638 px |
| PDF image bounds | 85.460×53.975 mm and 85.725×53.975 mm |
| Maximum PDF raster-bound rounding | 0.140 mm from the 85.6×54 mm CSS box (sub-CSS-pixel print quantization) |
| Admin/editor text in PDF | None (`pdfplumber` extracted an empty text layer) |
| Clipping/overlap | None; both image bounds are within the A4 page and the 300 DPI render was visually inspected |

`pdfinfo` verified the page format and `pdfplumber` independently measured the page, embedded image count, source sizes and bounds. The 300 DPI Poppler render confirms both cards are sharp, separated, fully contained and free of application chrome.

The browser regression additionally covers unsupported-file errors; front/back loading; obvious replace/remove actions; complete non-truncated warnings; mismatched source aspect ratios; default aspect preservation for general/custom sizes; non-stretching fixed-card output; crop zoom/pan/reposition/rotation; replacement, clear and reset; side-by-side and stacked print arrangements; multi-page overflow; 1024 and 1280 desktop layouts; mobile stacking; light/dark themes; and print cleanup. Physical printer calibration remains an operator/printer-driver check at **100% / Actual size** with headers, footers and driver scaling disabled.
