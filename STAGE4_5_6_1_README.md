# CGS 0.4.5.23 — Stage 4.5.6.1: full and partial goods receipts

Base: 0.4.5.22, migration 036. Apply only to that accepted baseline.
Patch contains changed source and new migration/test files, not a full installation. No configuration, data, vendor or uploaded images are included. Back up code and databases separately before installation. Close active CGS sessions during installation and migration.

## Local TEST first

```sh
cd /Applications/MAMP/htdocs/cgs_test
unzip -o "$HOME/Downloads/CGS_Stage4_5_6_1_Goods_Receipts.zip"
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/migrate.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_goods_receipts.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_goods_receipts_db.php
```

Verify the local config selects `cgs_test` and the banner says TEST / 0.4.5.23 before using the application. Migration 037 creates receipt tables and extends the PO status enum. Run the existing regression suite using your usual command; it was not included in the uploaded archive. The new database test is local TEST-only, requires an active supplier-linked warehouse SKU and operations/admin user, and rolls back fixture rows and stock updates. Auto-increment sequences may advance. Run with no concurrent test usage.

## Manual acceptance

1. Record stock, reserved quantity, incoming quantity and forecast for a warehouse SKU. Create/issue a 10-unit PO. Check incoming rises by 10. Open Procurement > Purchase orders > PO > Goods receipts.
2. Post a partial receipt: accepted 4, damaged 1, missing 1. Use a unique supplier delivery reference. Verify receipt ID, history, physical +4, incoming balance 6, reservations unchanged, status Partially received. Check forecast and delivery alerts.
3. Resubmit the same form from an old browser tab. It must reject the stale version. Reload and attempt another receipt with the same nonblank delivery reference: reject. Try accepted 7 or accepted 6 + damaged 1: reject without stock change.
4. Post full remaining receipt with a different delivery reference (or leave blank). Verify physical +10 total, incoming zero, status Fully received; no receipt form remains. Check original PDF and amendment history, receipt history and stock ledger. Verify manual reservations are possible for newly available stock.
5. With another issued PO containing two SKUs, post selected partial lines, discrepancy-only receipt, then subsequent delivery. Only accepted units affect stock. Try receiving a draft or cancelled PO, and a non-warehouse accepted SKU; expect rejection.
6. After partial receipt, try an amendment reducing ordered quantity below accepted units: reject. A valid amendment reduces only outstanding stock, and preserves original and revised PDFs. Cancellation removes only outstanding incoming quantities and preserves accepted stock/history.
7. Open a forecast supply breakdown and verify total quantity aligns under Forecast qty. Check access with a user without operations access. Run existing regressions.

## Promote to Dev only after acceptance

```sh
cd /Applications/MAMP/htdocs/cgs
unzip -o "$HOME/Downloads/CGS_Stage4_5_6_1_Goods_Receipts.zip"
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/migrate.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_goods_receipts.php
git status --short
```

Verify DEV / 0.4.5.23 and database `cgs`. The rollback fixture test intentionally refuses Dev. Use your normal regression suite. Do not run the older sync script unless its allowlist has been updated for this release. Review diff and commit/tag after acceptance. Do not deploy to hosted TEST until local validation passes.

## Behaviour and boundaries

- Accepted quantities only increase warehouse stock; damaged/missing quantities are recorded but remain outstanding until replacements arrive or the supplier agrees an amendment/cancellation. No automatic reservations.
- A PO is issued while outstanding; displayed as Partially received when any units accepted. `received` is terminal for receiving. Original PO quantities remain intact unless explicitly amended.
- To preserve the existing supply-mode distinction, accepted SKUs must already be configured as warehouse stock. Configure supplier-only/unconfigured SKUs in Inventory before receipt. No automatic supply-mode changes.
- Unique internal GR reference; optional supplier delivery reference must be unique within a PO if supplied. PO row version and locks prevent stale/double submission; blank reference cannot identify a deliberately re-entered later receipt.
- Operations and system administrators retain access; same existing CSRF and transaction path. No receipt reversals, automatic allocation, cost revaluation, invoicing or supplier claims in this stage.
- Validation performed in packaging environment: PHP syntax lint and 22 database-free tests. Live MySQL migration, integration test, browser rendering and earlier regressions not run here (archive lacks bin/config and environment has no MySQL/PDO driver). The supplied DB test is ready for local validation.
