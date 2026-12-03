# Stage 4.5.5.4.2 — Sales order delivery commitments
Release 0.4.5.21. Requires accepted 0.4.5.20 and migration 035. Apply all files and run bin/migrate.php for migration 036. Do not run migration SQL independently unless recovering a documented failure.

Forecast supply breakdown is produced by the engine, with outstanding, available, forecast-used and remaining quantities for each dated PO. Unknown/overdue incoming dates remain unconfirmed. Operations-authorised users can follow PO links. The forecast remains read-only and does not reserve inventory.

Existing orders: confirmed first, then required date (unspecified last), then order ID. All physical reservations protected, own demand not counted twice. Recorded orders are lower priority than confirmed orders. Whole-order forecast uses latest component window. Manual/custom items and special requirements without reliable production information prevent a complete date forecast; plain extras/charges do not. Collection uses dispatch readiness, no delivery transit. Artwork approval is order-wide. Promised date requires explicit customer agreement to change, stored independently of dynamic forecasts; archived PDFs unchanged. Audit event sales_delivery_commitment records changes. No global alerts yet.

Run `php bin/test_delivery_forecast.php` (51 checks). Regression suites procurement, procurement controls, inventory, allocation, purchase order and purchasing authority: 205 checks; total 256. PHP lint and ZIP integrity verified; live MySQL and browser acceptance not performed.

New manifest paths: app/sales_delivery.php, database/migrations/036_sales_order_delivery.sql, STAGE4_5_5_4_2_README.md. After local acceptance sync DEV and run migration against DEV if not already applied by sync utility; deploy same files to hosted TEST and apply migration using PHP 8.3. Preserve environment config and data.
