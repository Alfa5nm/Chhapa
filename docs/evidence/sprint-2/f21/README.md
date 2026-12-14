# F21 verification

Verified on 14 December 2026 (Asia/Dhaka), with application commit `d672ffe`. The complete PHPUnit suite passed on SQLite using PHP 8.5.12 and Laravel 12.72.0 with **32 tests and 261 assertions**. The F21 suite covered exact-edge placement, reopening, rotated overflow, unrelated areas, revision isolation, access control, and the static preview.

Chrome with a separate seeded MariaDB database confirmed that both models rotate, an out-of-bounds placement disables saving, and the valid mug placement reopens after saving. The customer opened the T-shirt preview directly from a new whiteboard snapshot. Ink & Clay prepress staff could view the order mockup without edit controls and received HTTP 403 for the unrelated T-shirt project. Disabling WebGL at a 390 px viewport kept the 2D preview and placement controls available without horizontal scrolling.

- [Mug with saved placement](01-mug-saved-placement.png)
- [T-shirt with a saved whiteboard snapshot](02-shirt-whiteboard-snapshot.png)
- [Mobile 2D preview with WebGL disabled](03-mobile-webgl-disabled.png)
