# Member 2 — Artwork versioning and palettes (F05 and F24)

**Rubab Sazda**

| Layer | Start here |
| --- | --- |
| Routes | [Artwork](../../../routes/features/artwork.php), [palettes](../../../routes/features/palettes.php) |
| Models | [ArtworkVersion](../../../app/Models/ArtworkVersion.php), [DesignAsset](../../../app/Models/DesignAsset.php), [ColorPalette](../../../app/Models/ColorPalette.php), [PaletteColor](../../../app/Models/PaletteColor.php) |
| Schema | [Migration](../../../database/migrations/2026_12_13_000004_create_artwork_and_palette_tables.php) |
| Request handling | [ArtworkController](../../../app/Http/Controllers/ArtworkController.php), [PaletteController](../../../app/Http/Controllers/PaletteController.php), [ArtworkPolicy](../../../app/Policies/ArtworkPolicy.php) |
| Presentation | [Artwork history](../../../resources/views/artwork/history.blade.php), [palette panel](../../../resources/views/palettes/panel.blade.php) |
| Verification | [ArtworkAndPaletteTest](../../../tests/Workflows/ArtworkAndPaletteTest.php) |

A customer can upload artwork or save a whiteboard snapshot as a version. The protected download route serves the image to [Member 3's mockup](../member-03-mockup/README.md). [Member 4's prepress workflow](../member-04-prepress/README.md) will also use the saved version ID. Palettes apply colors to [Member 1's editable design elements](../member-01-whiteboard/README.md).
