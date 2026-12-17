# Issue #21 browser evidence

Captured from the real KDH Laravel application in headless Google Chrome 159.0.8154.58 on Windows 10 (Intel Core i3-6006U, 4 logical CPUs, 11.9 GB RAM). The browser test uses 2400×1600 and 1800×1200 synthetic JPEG sources and drives Chrome pointer events through the crop overlay.

## Screenshots

| Viewport | Before | Refined workspace | Precision crop dialog |
| --- | --- | --- | --- |
| 1366×768 | [Before](before-1366x768.png) | [Workspace](after-workspace-1366x768.png) | [Crop](after-crop-1366x768.png) |
| 1920×1080 | [Before](before-1920x1080.png) | [Workspace](after-workspace-1920x1080.png) | [Crop](after-crop-1920x1080.png) |

## Measured results

| Measurement | 1366×768 | 1920×1080 |
| --- | ---: | ---: |
| Load both source images and first previews | 549 ms | 553 ms |
| Crop pointer frames sampled | 13 | 13 |
| Maximum JavaScript work in one drag frame | 1.0 ms | 1.5 ms |
| Total JavaScript work across the drag | 5.9 ms | 6.0 ms |
| Interactive corrected-preview runs | 98.4 / 93.7 / 175.2 ms | 118.8 / 106.1 / 167.4 ms |
| Canvas resizes during pointer movement | 0 | 0 |
| Long tasks during the measured drag | 0 | 0 |

The browser regression also checks exact pointer-to-source mapping through letterboxing, zoom and pan; live result refresh; non-destructive cancel/apply; keyboard-compatible crop state; front/back replacement and clearing; side-by-side and stacked print arrangements; multi-page overflow; exact `210mm × 297mm` A4 and `85.6mm` placement markup; 1024 and 1280 desktop layouts; mobile stacking; light/dark themes; and zero desktop page overflow.

These numbers describe this test machine and synthetic source set, not a guaranteed upper bound for every customer image or device. Physical printer calibration remains an operator/printer-driver check at 100% / Actual size.
