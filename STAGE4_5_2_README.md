# Stage 4.5.2 — Order management and confirmation (0.4.5.3)
Baseline: accepted release 0.4.5.2. Back up TEST code and database; overlay this patch; run bin/migrate.php (026). Existing orders default to Recorded. Do not rerun a partially applied migration without inspecting the schema.

Quotation acceptance and decline notes/reference are optional; withdrawal reason remains mandatory. Accepted contact and method remain required.

Recorded orders can amend customer PO, requested date and internal notes, with a reason. No changes to agreed prices, addresses, fulfilment or source quote. Confirm archives a branded PDF in MySQL and locks administrative amendments. Recorded or confirmed orders may be cancelled with a reason; original confirmation and accepted quotation remain historical records. No replacement order, email, inventory, payment, credit exposure, dispatch or refund actions are included. Confirmed status is not permission to dispatch. PDF uses company details from the original issued offer and confirmed customer snapshot; internal notes/costs excluded. No customer-facing cancellation notice is generated. Staff must communicate cancellation separately.

Tests: php bin/test_order_management.php --pdf (33 expected including native PDF); php bin/test_quotation_outcome.php (33); php bin/test_sales_order.php (35). 32 management tests and 273 regression tests passed without Dompdf. Live MySQL and Dompdf not tested here. Test amendment, confirmation, archive retrieval, cancellation, stale form protection and original totals in TEST before DEV sync.

Add to sync manifest: app/order_management.php, bin/test_order_management.php, database/migrations/026_order_management.sql, STAGE4_5_2_README.md. Existing Dompdf installation required in both environments. Sync preview then apply after TEST acceptance. No commercial data copied.
