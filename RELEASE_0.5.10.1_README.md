# CGS 0.5.10.1 — Guided supplier catalogue promotion

Apply over 0.5.10 (migration 044 already applied). No new database migration. Back up code and database first; unzip into cgs_test, then cgs after acceptance. No environment configuration or image files are included.

Products > Add from catalogue: select eligible supplier rows, use Search / save selection or Previous / Next to keep the selection across pages (maximum 100), then configure only the selected rows. Remove an item or go back without losing the remaining entries. Choose separate draft products, one grouped draft product or existing parent. Bulk prices/allowances are defaults for blank row values. The full supplier description is shown; individual parent descriptions can be edited and variant names retain the existing 150-byte maximum. Variant options use one Option=Value per line. Margin uses selling price; markup uses estimated cost. All prices exclude GST.

Review shows the actual planned SKUs and destination. No database product writes occur until final confirmation; confirmation revalidates the plan and commits atomically, with all new variants inactive. New parent products remain drafts. Existing parent product details are not changed. Supplier images use the current approved associations only. Image uploads and higher-resolution supplier image import are deferred.

Also resolves a PHP function name collision between shop profile and supplier promotion in 0.5.10.

Run `php bin/test_supplier_promotion_5101.php` and `php bin/test_supplier_promotion_draft.php`. Tests use PDO doubles / source checks, not a live database. Test actual promotions and rollback locally before moving to Dev. Review site can remain unchanged until next accepted milestone.
