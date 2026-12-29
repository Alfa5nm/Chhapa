# Order approvals

Use **Orders → Details** for the order you are working on. Each item has a separate artwork version and customer decision.

1. The customer picks a saved artwork version when ordering or uses **Upload artwork** on the order. The page shows automatic checks for dimensions, file type, printable area, resolution and colour suitability.
2. The designer or business admin opens the same order. Check the file and the five findings. Use **Review & send proof** to record the findings under the signed-in reviewer and send this version. Use **Review individual checks** to investigate a warning, record corrections or fail the file. A failed review blocks sending.
3. The customer opens the order, checks the preview and chooses **Approve proof** or **Request changes**. A rejected proof needs a new version. Earlier decisions stay in proof history.
4. Approval of the last item releases the order. Production staff open **Schedule job** for the correct item, choose a compatible machine and book a time. Release alone does not start a job.
5. Staff record production progress and quality checks. **Handovers** and **Invoice** open the existing fulfillment and finance pages. A fully delivered and paid order shows a confirmation.

## Integration checks

- F05 keeps artwork versions separate. Changing artwork before scheduling withdraws a release and requires new checks.
- F06 records the reviewer and findings. F07 ties the decision to the order item and artwork version. Only the customer who placed the order can decide.
- F13 checks the entire order on the scheduling board and on submission. Machine capability, maintenance and stock rules still apply.
- F17 and F18 use accepted quantities, handover history and invoice balances. The progress display does not change any of these records.

The approval actions use ProofController and ProofService. OrderProgress supplies the stage and next action to the order views. The existing preflight and proof history pages remain available.

Run the regression cases in tests/Workflows/ReviewAndProofTest.php and tests/Workflows/JobSchedulingTest.php with the full PHPUnit suite.
