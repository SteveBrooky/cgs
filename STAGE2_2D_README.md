# CGS Stage 2.2D — recurring supplier price lists
Requires Stage 2.2C.2 and migrations 001–008. Back up application, database and uploads. Merge package with rsync, run migration 009. Add `/config/supplier_workbooks/` to .gitignore (do not replace existing .gitignore). Back up archived workbooks separately; they are confidential and not source code.

## First check
Run `php bin/test_supplier_updates.php` using MAMP PHP. No DB writes. Re-stage original approved workbook using existing `bin/import_parsett.php ... --stage` to archive it: duplicate import is detected, no database changes. Archive path is printed. Original hash must match the original approved import.

## Future supplier updates
Use the full new `.xls` workbook, preview then stage via existing CLI. Stage archives the unchanged workbook by SHA-256 under config/supplier_workbooks, protected by Apache and restrictive permissions. Use the printed archive path for `bin/import_parsett_images.php ... --preview` then `--apply`. Review pending import in Products > Supplier catalogue / import review. Compare old/new supplier data, exceptions and SKU/bundle margins. Approval rechecks current baseline and cost plan, then updates only eligible linked costs and pointers atomically; reject leaves existing approved snapshot and products intact. Latest approved snapshot is current. Old snapshots remain viewable, not promotable. Review status is not a guarantee that every row is purchasable.

## Safeguards and limits
No change to selling prices, active flags, product descriptions, existing CGS photos or stock. A changed purchasing unit, missing or duplicate reference, unconfirmed price, mismatched currency or a source cost different from the linked supplier price blocks automatic update; review manually. Only promoted SKUs are tracked automatically. Manual photo choices and primary selections carry for unique matching references with unchanged units; hidden links are matched by image hash, changed photos may require fresh review. Old links and files remain intact. The known merged-photo defect is not fixed. Historical supplier snapshots and per-SKU decisions retained. No per-row approval overrides, live FX, or browser upload yet. New snapshots must have images attached before approval. If testing with a modified workbook, use a disposable copy of the database/application and restore afterward, or reject the pending snapshot. Do not approve fictional costs in your working catalogue.

## Testing
PHP syntax checked; pure comparison tests run against synthetic ASCII refs (local test environment lacks mbstring, so an ASCII uppercase shim was used there). Actual MAMP MySQL, workbook and browser approval integration still require local testing. No new Composer dependency.
