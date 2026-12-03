# CGS 0.4.5.27 — Stage 4.7.5 Full and partial dispatch

Prerequisite: accepted 0.4.5.26 and migration 038. Back up files and databases. Install during a quiet period. Apply migration 039 before opening updated screens. Do not rerun the SQL manually if already applied. No configuration or data files included.

## TEST
```sh
cd /Applications/MAMP/htdocs/cgs_test
unzip -o ~/Downloads/CGS_Stage4_7_5_Dispatch.zip
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/migrate.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_dispatch.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_release_authorisation.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_fulfilment.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_goods_receipts.php
```
Run existing regression suite. Confirm release 0.4.5.27. The logic tests are safe in both environments. Optional additional integration check (TEST only): choose an authorised, fully reserved, not-yet-dispatched disposable test order with at least two physical order units. Replace ORDER_ID with the numeric sales order ID (not SO- prefix):
```sh
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_dispatch_db.php ORDER_ID
```
This runs partial and final dispatch through the shared commit routine inside a rolled-back transaction. It requires no concurrent changes to the test order; auto-increment sequences can advance. It does not test the browser POST path, so perform manual acceptance too. No MySQL driver/server was available during package development, so the SQL migration and integration test are not yet executed.

## Manual acceptance
1. Create/confirm an order for 10 warehouse units. Record verified payment or approved account and authorise release. Check automatic reservations. For custom work use the new manual production confirmation (Sales/Operations) before authorising release.
2. Delivery or Operations: open Delivery, select order, check defaults are 10. Change to 4 and confirm after physical handover. Check history DS reference, staff and time, stock decreases 4, this reservation decreases 4, other reservations unchanged, inventory demand decreases 4, forecast considers only six outstanding. Original order/price unchanged.
3. Try stale submission, zero/negative/excess quantities and missing confirmation; no stock changes. Put order on hold; ensure dispatch blocked; lift hold and reauthorise. Test a credit hold and payment correction as well.
4. Dispatch remaining six; verify Fully dispatched in Sales/Delivery, no stock demand, no open delivery risk alert, no reservation, history retained. Attempt to repeat; blocked. Test multiple SKUs, whole bundles and collection. Check stock count row version advances, preventing stale stock count overwrites. Check browser checkbox alignment. Check role restrictions (Sales cannot dispatch unless also Operations/Delivery or admin).
5. Check unpaid orders and unapproved credit are blocked. Confirm production-only attestation does not move stock.

## DEV (only after TEST acceptance)
```sh
cd /Applications/MAMP/htdocs/cgs
unzip -o ~/Downloads/CGS_Stage4_7_5_Dispatch.zip
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/migrate.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_dispatch.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_release_authorisation.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_fulfilment.php
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_goods_receipts.php
git status --short
```
Run original regression suite and browser smoke test. Do not run database fixture in Dev. Follow normal Git and hosted TEST process.

## Deliberate scope and limitations
- Existing release approval requires full outstanding allocation and payment/account clearance. Partial shipment of an already-authorised order is supported; releasing available stock against an order with a shortage is not yet supported.
- Manual production completion applies to the whole current order; no production tracking/picking workflow. Warehouse SKU/bundle quantities are dispatchable; custom-only or service-only orders remain manual and are not handled by this stock dispatch workflow. Bundle components are deducted as a whole bundle. Non-stock lines are not independently dispatched.
- Sales status remains confirmed internally; separate dispatch timestamps distinguish partial/full dispatch in Sales and Delivery and remove fully dispatched orders from open demand/risk alerts. Financial completion remains future stage 4.7.7.
- Amendments, cancellation and changes to promised delivery/artwork are blocked after first dispatch to protect archived quantities and line indices. Returns/reversals and post-dispatch reconciliation require future design. Hold or payment correction still available for remaining dispatches. No tracking, email or Xero invoice yet.
- Patch reconstructed from accepted archive and incremental releases; check local independent changes before overwriting.
