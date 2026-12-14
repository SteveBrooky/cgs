# CGS 0.5.12.1-A2
Requires accepted 0.5.12.1-A1. No database migrations. Patch only; no configuration, database data, uploads or dependencies included.

- Quote and sales order registers show Cash Sale purchaser names and support purchaser name searching, using existing JSON snapshots. Ordinary customer names, filters and pagination retained.
- Cash Sale order amendments permit transaction-specific billing and delivery address edits before dispatch. Existing agreement, review and history safeguards retained. Collection clears delivery address. Purchaser identity and original accepted offer remain unchanged.

## Installation
Extract into a dedicated folder; from its root run the following after backing up affected files:

```sh
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && \
rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && \
rsync -av index.php RELEASE_0.5.12.1_A2_README.md /Applications/MAMP/htdocs/cgs_test/
cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cash_sale_05121a2.php
```
Expected: 12 checks passed. Test purchaser search on both registers, normal customer search, address amendments including collection and delivery, agreement requirement, amended confirmation, and unchanged original quotation. No amendments after dispatch. No live database/browser testing performed during patch preparation.

After acceptance repeat commands replacing /cgs_test with /cgs; Dev must already be on A1. The previous A1 catch-up utility is version-specific; do not run it against A2.
