# CGS 0.5.13-D3A — Authorised checkout lock
Baseline: accepted 0.5.13-D2.3. No migration or config changes. This is an intermediate D3 increment, not order creation. Simulated payments remain test-only. Account requests remain pending.

The session tracks the server-generated payment key. On each shop request the payment record is checked. Successful authorisations are reviewed from the immutable persisted snapshot, not recalculated cart data. Cart and checkout POSTs cannot modify that checkout; cart GETs display purchase review instead. The header links to the review. The review does not expose details to a different signed-in account. Declined and cancelled payments remain editable. No cart is cleared or sales order created.

Limitations: recovery is within the current browser session. A legacy D2.3 authorisation can be recovered if the original checkout still calculates the same key; older changed or expired sessions need future reconciliation. There is no new-purchase reset in this intermediate increment; use a fresh private browsing session for separate successful test purchases. Existing authenticated session expiry rules apply. Live MySQL/browser tests required. Account purchase approval, order creation, credit exposure, stock allocation and post-order new cart are D3B work. Stripe remains excluded.

Installation: extract into a dedicated directory. Back up the affected files. From that directory, run for TEST:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && \
rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && \
rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && \
rsync -av index.php RELEASE_0.5.13_D3A_README.md /Applications/MAMP/htdocs/cgs_test/
cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_0513d3a.php
```
After acceptance, repeat with `/Applications/MAMP/htdocs/cgs/` (Dev must be at D2.3). Expected: 25 D3A checks passed. D1, D2, D2.3 regression checks total 70. Tested using PHP 8.4, mock PDO and rendered HTML only.
