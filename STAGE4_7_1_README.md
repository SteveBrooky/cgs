# CGS 0.4.5.24 — Stage 4.7.1 Fulfilment Workspace and Order Readiness

Baseline: accepted release 0.4.5.23, migration 037. Reconstructed from Archive(7).zip plus the accepted goods receipts patch. No new migration, configuration, vendor files or data changes. This is a source-only incremental release. Back up before installation. If local files were independently changed after the accepted release, compare before overwriting.

## Install on local TEST

```sh
cd /Applications/MAMP/htdocs/cgs_test
unzip -o ~/Downloads/CGS_Stage4_7_1_Fulfilment.zip
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_fulfilment.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_goods_receipts.php
```

Expected 28 fulfilment and 22 goods receipt checks. No database writes. Run the existing regression suite using the established local command. Migration 037 must already be applied; no new migration is required. Verify release 0.4.5.24 in the browser.

## Acceptance

1. Delivery is now available to Sales, Operations, Delivery and system admin; a user without an authorised role cannot access the route. Verify dashboard tile and menu.
2. Search by order number, customer or customer PO; use readiness filters. Recorded and confirmed orders appear; cancelled orders do not. Confirm pagination with more than 50 matching orders if available.
3. Open a recorded order: confirmation remains a blocker. Confirm it through Sales and return to Delivery: check updates.
4. Prepaid and deposit orders must show payment confirmation required, even with stock allocated. Approved account must match agreed account terms and current active approval. Use authorised customer settings to place on hold, verify the indicator, and restore the original settings. Never treat the account indicator as dispatch approval.
5. Compare stock required and reserved with the Inventory module; unallocated stock or incoming POs are not reservations. Partial allocation remains a blocker. Allocate full demand through Inventory and refresh. Bundle quantities use the saved component breakdown; amendments use the current order snapshot.
6. Custom items, special requirements, and configured custom lead times require production review even with approved artwork. Ordinary extras (e.g. freight) with no special requirements do not automatically block production.
7. Verify delivery address/contact against the confirmed order. Collection requires a contact, not a delivery address. Check required and promised dates and forecasts against Sales. Verify role-appropriate source links and back navigation.
8. An otherwise ready order displays Checks complete – release pending; no dispatch or payment confirmation action exists. No stock, commercial data, payments or accounting records are modified by viewing the workspace.
9. Verify existing goods receipt, procurement and sales screens continue to operate.

## Dev after acceptance

```sh
cd /Applications/MAMP/htdocs/cgs
unzip -o ~/Downloads/CGS_Stage4_7_1_Fulfilment.zip
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_fulfilment.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_goods_receipts.php
git status --short
```

Run existing regression suite and browser smoke test, then commit/tag using existing release procedure. Do not run database fixture tests in Dev. No migration in either environment. If using the older TEST-to-DEV sync script instead of direct patching, its explicit allowlist must first be reviewed for new files; do not bypass its safeguards.

## Design limits

Read-only live assessment, not release authorisation. Payments/holds at the order level and their audited confirmation workflow are Stage 4.7.2. Customer credit hold and current account approval are read from existing settings. No Xero/Stripe integration, production completion, picking, dispatch, partial release, or order completion in this package. No identifiable physical demand is flagged for manual review. Existing forecasts are displayed on order detail and do not determine stock readiness. Checks are advisory; future dispatch must revalidate within a transaction. The register currently assesses all matching open orders before paginating, acceptable for early small volumes but should be reviewed with larger data sets.

## Validation in packaging environment

28 new pure PHP checks, 22 previous pure goods-receipt checks, 44 PHP syntax checks passed using PHP 8.4.24. No MySQL driver/server available here, so live SQL, rendering, local PHP 8.3.28 and the full existing regression suite remain TEST acceptance items. Existing bin directory was absent from the original archive apart from files supplied by the goods receipts patch.
