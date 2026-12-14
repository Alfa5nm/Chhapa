# Member 4 — Prepress, proof approval, and design feedback

**Kazi Saleh Ahmed Nuren**

| Feature | Responsibility |
| --- | --- |
| F06 Preflight | Record findings about an artwork version, including dimensions and printable-area fit. |
| F07 Proof approval | Record approval of a specific order item and artwork version. A newer upload needs a new approval. |
| F25 Design feedback | Keep feedback and revisions traceable to the order item and artwork version. |

The shared foundation is [Order](../../../app/Models/Order.php), [OrderItem](../../../app/Models/OrderItem.php), and [OrderPolicy](../../../app/Policies/OrderPolicy.php). Use [Member 2's private artwork version](../member-02-artwork-palettes/README.md) and [Member 3's printable area and mockup viewer](../member-03-mockup/README.md) during review. Feedback can direct a customer back to [Member 1's whiteboard](../member-01-whiteboard/README.md) for revisions.

[Prepress routes](../../../routes/features/prepress.php) connect to the [preflight](../../../app/Http/Controllers/ArtworkCheckController.php), [proof](../../../app/Http/Controllers/ProofController.php), and [feedback](../../../app/Http/Controllers/FeedbackController.php) controllers. Preflight and proof review link to the exact artwork version in the mockup viewer. Preflight checks the saved rotated placement and locks placement edits for that version.

[ReviewAndProofTest](../../../tests/Workflows/ReviewAndProofTest.php) covers the review flow, denied cross-business access, and a new upload after proof approval.
