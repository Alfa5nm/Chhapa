# Member 1 — Design whiteboard (F23)

**Jarif Ihtisum Khan**

| Layer | Start here |
| --- | --- |
| Routes | [Whiteboard routes](../../../routes/features/whiteboard.php) |
| Models | [DesignProject](../../../app/Models/DesignProject.php), [DesignTemplate](../../../app/Models/DesignTemplate.php), [DesignElement](../../../app/Models/DesignElement.php) |
| Schema | [Migration](../../../database/migrations/2026_12_13_000003_create_design_whiteboard_tables.php) |
| Request handling | [DesignController](../../../app/Http/Controllers/DesignController.php), [CreateDesignRequest](../../../app/Http/Requests/CreateDesignRequest.php), [SaveDesignRequest](../../../app/Http/Requests/SaveDesignRequest.php), [DesignProjectPolicy](../../../app/Policies/DesignProjectPolicy.php) |
| Presentation | [Design views](../../../resources/views/designs/), [whiteboard JavaScript](../../../public/js/whiteboard.js) |
| Verification | [DesignWhiteboardTest](../../../tests/Workflows/DesignWhiteboardTest.php) |

Create a project, place or edit elements, and save the design. Saving a snapshot calls [Member 2's artwork workflow](../member-02-artwork-palettes/README.md). New projects tied to supported variants use [Member 3's printable area](../member-03-mockup/README.md). Existing whiteboards store their own canvas dimensions.
