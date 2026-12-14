# CGS 0.5.13-D3B.2B.2 — Online account orders
Baseline: accepted D3B.2B.1b, migrations through 053. No new migration.

In TEST/Dev, approved primary contacts can select account purchasing, then explicitly Place order on account. The existing server-side checkout snapshot is revalidated before confirmation. The payment row and customer row are locked; current account eligibility and conservative order commitments are checked, then account authorisation, order creation, PDF, confirmation and reservation are committed together. No actual receipt is recorded. Existing release controls apply; mismatched online account authorisation blocks release. Simulated card payments are unchanged.

Credit is an intentionally conservative approximation, not an AR balance. All recorded/confirmed non-cancelled orders with account terms (including quotation-based, dispatched, completed and invoiced orders) count at their current full GST-inclusive value. No settlement deductions or Xero balances yet. Cancelling an eligible undelivered order releases its commitment. Staff customer commercial panel displays commitments. Existing staff sales/amendments are not subject to a new credit-limit enforcement rule in this increment. Concurrent database behaviour and live PDF generation require local testing. Account purchases remain restricted to TEST/Dev; no Stripe integration. Historical cross-session recovery and split dispatch enforcement are deferred.

Back up source and DB, extract ZIP into a dedicated folder. From that folder install TEST:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.13_D3B.2B.2_README.md /Applications/MAMP/htdocs/cgs_test/
cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_0513d3b2b2.php
```
After acceptance, install Dev from the extracted folder:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs/shop/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs/bin/ && rsync -av index.php RELEASE_0.5.13_D3B.2B.2_README.md /Applications/MAMP/htdocs/cgs/
cd /Applications/MAMP/htdocs/cgs && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_0513d3b2b2.php
```
Dedicated shop DB user needs existing D3B permissions, including SELECT on customer sales orders and update/insert on payment requests/events. Do not deploy to production. Test a fresh eligible account order, credit hold after selection, combined commitment exceeding limit, cancellation, repeated submission, simulated card regression, fulfilment and invoice handover. Use test inventory only.
