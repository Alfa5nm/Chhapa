# Pickup, delivery and invoicing

Run `php artisan migrate` and open **Handovers & invoices** at `/dispatch`. The migration adds four tables for F17 and F18. Existing orders and stock records stay in place.

| Role | Access |
| --- | --- |
| Customer | View their own handovers, receipts and issued invoices |
| Quality and fulfillment staff | Record pickup or delivery and attach private evidence |
| Finance staff | Issue one invoice per order and record charges or discounts |
| Business administrator | Both staff workflows within their business |

## F17 · How many units can leave?

For an order of 24 mugs, suppose QC accepts 20 and the customer picks up 8. The order still needs 16 mugs. Only 12 more may leave until QC accepts the rest. The handover saves the staff member, method, time, quantity and optional evidence. The download checks ownership again.

## F18 · How much is due?

A 24-mug order at BDT 280 each costs BDT 6,720. A BDT 20 discount and BDT 50 delivery fee bring the total to BDT 6,750. A posted payment of BDT 2,000 leaves BDT 4,750. Each adjustment has its own reason, staff member and timestamp. The original lines keep their issued prices.

## Connections to the other modules

- **Member 1** supplies `quality_checks.production_job_id` and `accepted_qty`. Each row counts newly accepted units. Cancelled jobs do not count. Without QC records the ready quantity is zero.
- **Member 2** supplies approved order quantities and `order_items.unit_price_snapshot`. Older schemas use the variant price. Missing prices block issuance. An approved or accepted change can supply a signed BDT amount in `order_changes.adjustment` or the JSON field `proposed_change.adjustment`. Quantity edits already reflected in the order should not be billed again.
- **Member 4** can call `Invoice::outstandingBalance()` while holding the invoice lock. The balance counts payments for the same invoice and business. If the payment table has a status column, only posted rows count. Otherwise each recorded payment counts.

Run `php vendor/bin/phpunit --filter FulfillmentAndInvoicingTest`. The tests supply minimal tables for missing modules. Verify these field names and replace the fixtures with the team’s own records when the modules are merged.
