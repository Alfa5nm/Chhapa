# F21 Interactive 3D Product Mockup

**Al Faridul Karim**

| Layer | Start here |
| --- | --- |
| Routes | [Mockup routes](../../../routes/features/mockup.php) |
| Models | [ProductTemplate](../../../app/Models/ProductTemplate.php), [PrintableArea](../../../app/Models/PrintableArea.php), [MockupConfiguration](../../../app/Models/MockupConfiguration.php) |
| Schema | [Migration](../../../database/migrations/2026_12_14_000005_create_mockup_tables.php) |
| Request handling | [MockupController](../../../app/Http/Controllers/MockupController.php), [SaveMockupRequest](../../../app/Http/Requests/SaveMockupRequest.php), [ArtworkPolicy](../../../app/Policies/ArtworkPolicy.php) |
| Presentation | [Mockup view](../../../resources/views/mockup/show.blade.php), [viewer JavaScript](../../../public/js/mockup-viewer.js) |
| Verification | [MockupTest](../../../tests/Workflows/MockupTest.php), [browser evidence](../../evidence/sprint-2/f21/README.md) |

From **Artwork history**, open an order item's version history and choose **Mockup**. From the whiteboard, save an artwork version and choose **Preview saved artwork**. Customers can save placement on their own versions. Staff belonging to the order's printer can inspect its preview during review.

- Ink & Clay MUG-01, 11 oz Gloss Sublimation, uses a 210 × 90 mm wrap.
- Threadline TEE-01, M Standard Screen printing, uses a 280 × 350 mm front.
- Placement stores the artwork center in millimetres from the area's top-left. Scale 1 fits the original aspect ratio inside the area. Rotation is in degrees, clockwise in the flat preview. The server checks the full rotated rectangle using the saved file dimensions.
- The whiteboard reads the structured area from `ProductVariant::productTemplate` and `ProductTemplate::printableArea`. Preflight can call `PrintableArea::containsPlacement()` with the center, scaled width and height, and rotation. Preflight and proof review link to `route('mockups.show', $version)`. After preflight, upload a new artwork version to change placement.
- PNG and JPEG are shown through the private artwork route. PDF and SVG are available through the protected download. The 2D area preview remains usable without WebGL. Print appearance can vary from either preview.

## Assets

The mug and T-shirt models are original Chhapa geometry produced by `python scripts/generate-mockup-models.py`. Both contain a UV-mapped `PrintableSurface` mesh. The app bundles Three.js 0.183.2 and the required loader and controls from the npm package. Its MIT license is included in `public/vendor/three/LICENSE`.
