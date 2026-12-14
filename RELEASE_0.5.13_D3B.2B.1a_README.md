# CGS 0.5.13-D3B.2B.1a – Automatic online confirmation and allocation

Prerequisite: accepted D3B.2B.1 (migrations through 052). Back up application and database in each environment. Apply TEST first, then Dev after acceptance. Keep local configuration, images, vendor and database data intact. No automatic backfill of existing orders.

New successful harness purchases create a confirmed online order, archive its original confirmation PDF, reserve available warehouse stock, and write the confirmation and allocation events in the same order transaction. The payment authorisation is already persisted separately: if the order transaction fails, it rolls back and the locked checkout can retry recording without another payment. Existing payment/order uniqueness remains in effect. NULL actor IDs on these system-generated events/allocations denote the online system, not a fabricated staff account. Staff operations continue to use their actual user IDs. Ordinary FREIGHT extra lines no longer require manual stock/production review; special requirements and other service lines remain subject to review.

Migration 053 makes the four actor foreign-key columns nullable. Foreign keys are retained. MySQL DDL may partially commit, so stop and investigate any migration failure before rerunning. Requires existing Composer Dompdf dependency for online confirmation PDF generation. If using a dedicated shop DB account, review/add only the required permissions: SELECT on order/variant/stock level/allocation records for locking and lookup, UPDATE on sales order status and row_version, INSERT on order confirmations, order events, stock allocations and allocation events. Existing payment and sales order insertion permissions remain required. MySQL versions may require additional privileges for locking reads; verify against the local server. Do not use staff database credentials as a workaround for shop permissions.

## TEST installation
Extract ZIP to ~/Downloads/CGS_0.5.13_D3B.2B.1a_Patch (mkdir and unzip -d explicitly).

```
cd ~/Downloads/CGS_0.5.13_D3B.2B.1a_Patch && \
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && \
rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && \
rsync -av database/migrations/ /Applications/MAMP/htdocs/cgs_test/database/migrations/ && \
rsync -av index.php RELEASE_0.5.13_D3B.2B.1a_README.md /Applications/MAMP/htdocs/cgs_test/ && \
cd /Applications/MAMP/htdocs/cgs_test && \
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/migrate.php && \
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_0513d3b2b1a.php --db
```

## Dev installation (after TEST acceptance)
Use the same commands with `/Applications/MAMP/htdocs/cgs` instead of `/Applications/MAMP/htdocs/cgs_test`. Run migrations and tests against Dev independently.

## Acceptance
- New simulated online purchase: immediately Confirmed, available stock reserved, physical stock unchanged. Verify original confirmation PDF and System – Online purchase audit actor.
- Partial and zero stock: reserve only available quantities, retain unmet demand. Existing reservations protected; test two purchases for the same SKU and bundles.
- Refresh completed purchase: no duplicate order or reservation; continue shopping and complete another purchase.
- Cancel before dispatch: staff releases reservation, audit actor is actual staff user.
- Existing recorded orders: manual confirmation still works; no automatic retroactive changes.
- Ordinary freight does not trigger manual stock review. Other services and special requirements still do.
- Simulated payment cannot release or dispatch goods. Quotation-based sales still require staff confirmation.

## Limitations and validation
No Stripe integration, final credit authorisation, automatic supplier PO, or split-dispatch enforcement in this increment. Allocation occurs at order recording, not payment initiation; stock may change before the order transaction and shortages remain open demand. Live payment stock race handling and customer consent for changed availability must be completed before Stripe goes live. No historical order recovery across expired sessions added here. Existing orders are not silently reconfirmed. The local `--db` test checks schema and generates an actual PDF but does not write database rows. Mock allocation and HTML tests and selected regressions were run in the build environment; live MySQL migrations, concurrent transactions, actual Dompdf rendering and browser acceptance must be tested locally.
