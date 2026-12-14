# CGS 0.5.12.1-A3 — acceptance corrections

Incremental patch for 0.5.12.1-A2. No database migrations. Apply TEST first, Dev only after acceptance. Back up the affected source files before applying. If Dev is behind A2, do not apply this incremental patch alone.

Changes:
- Explicit utf8mb4_unicode_ci comparison for customer and Cash Sale purchaser names in both registers; partial name matching is case-insensitive (not fuzzy spelling correction).
- Recorded orders have an order-address amendment path in Order management; Cash Sale addresses are transaction-specific, ordinary customers choose existing active addresses. Address/fulfilment changes require agreement notes. Confirmed orders use the existing commercial amendment path, now linked near the address display. Cancelled/dispatched orders remain locked.
- Guests may start account registration at the address-entry or address-confirmed stage. Current contact details prefill registration. The address form is retained in the same browser session and restored for review only after sign-in to the same verified email. No automatic address-book writes, credit approval, order creation or payment. Different accounts cannot inherit guest address data.

Install (Mac Terminal; archive has no enclosing folder):

```sh
cd ~/Downloads && mkdir -p CGS_0.5.12.1_A3_Patch && unzip -o CGS_0.5.12.1_A3_Patch.zip -d CGS_0.5.12.1_A3_Patch
cd ~/Downloads/CGS_0.5.12.1_A3_Patch && rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.12.1_A3_README.md /Applications/MAMP/htdocs/cgs_test/
cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121a3.php --db
```

Expected: 33 checks passed (26 unit/source checks + 7 read-only MySQL smoke checks). Run without --db for unit/source checks only. The live MySQL checks were not executed by the developer environment. Verify searches with status All, edit recorded and confirmed orders and review documents/history, then test guest registration including verification and sign-in in the same browser. Use different email to verify no draft transfers.

After acceptance (Dev must be A2):

```sh
cd ~/Downloads/CGS_0.5.12.1_A3_Patch && rsync -av app/ /Applications/MAMP/htdocs/cgs/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs/shop/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs/bin/ && rsync -av index.php RELEASE_0.5.12.1_A3_README.md /Applications/MAMP/htdocs/cgs/
cd /Applications/MAMP/htdocs/cgs && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121a3.php --db
```
