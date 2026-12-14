# CGS 0.5.13-D3A.1 — Sign-out payment session isolation
Baseline: D3A. Sign-out already clears the cart and checkout draft, but retained payment_active_key, payment_secret and payment_retries. Clear those three session values on successful sign-out as well. Existing payment requests, events and snapshots are untouched. The same browser can sign in again and start a fresh purchase. The authorisation lock remains effective until sign-out in D3A. This is a test-only intermediate increment; no order creation, historical purchase review or cross-session recovery is added. Reconciliation of old authorised snapshots remains D3B work. No migration/config changes.

Extract ZIP into a dedicated directory; back up affected files. From extracted directory:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && \
rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && \
rsync -av index.php RELEASE_0.5.13_D3A.1_README.md /Applications/MAMP/htdocs/cgs_test/
```
Then sign out of the public shop again to clear an already stale pointer, sign in and start a new purchase. Test an identical cart as well as a different cart. Verify authorised checkout remains locked before sign-out.
```
cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_0513d3a1.php
```
Expected 16 checks. After acceptance repeat with cgs in place of cgs_test (Dev at D3A). PHP 8.4 syntax validation; 16 new checks and 140 regression checks passed. Live MySQL/browser testing outstanding.
