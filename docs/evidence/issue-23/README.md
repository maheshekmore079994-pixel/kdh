# Issue #23 — Image Toolkit evidence

- [1366 × 768 workspace](image-toolkit-1366x768.png)
- [1920 × 1080 workspace](image-toolkit-1920x1080.png)

Both screenshots were captured by the real-Chrome regression flow after loading an EXIF-oriented JPEG and a transparent PNG, editing crop/rotation, and producing successful 200 × 230 px application outputs below 50 KB.

The browser regression also verifies mm + DPI conversion, aspect locking, impossible-target warnings, PNG transparency, sequential batch processing, ZIP download, reset/clear behavior, browser-local privacy, and absence of the admin sidebar.
