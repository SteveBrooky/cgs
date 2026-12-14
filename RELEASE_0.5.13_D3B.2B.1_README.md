CGS 0.5.13-D3B.2B.1 — Online order stock reservation at staff confirmation
Baseline: accepted D3B.2A, migration 052 already applied. No new migration.

This increment automatically reserves available, unreserved warehouse stock when an authorised staff user confirms a recorded online order. It uses the original order lines and bundle components, locks SKU and stock rows using the existing allocation protocol, and records allocation events against the actual confirming staff user. Confirmation, reservations, events and confirmation PDF are committed in the same transaction. Shortages remain visible in the existing confirmed demand and stock/supply assessment; no physical stock is removed and no supplier order is generated. Existing recorded/confirmed quotation orders are unchanged. Existing confirmed online orders are not retroactively allocated; use the existing manual allocation workspace for those. Cancellation continues to release reservations. Allocation is first-confirmed against unreserved stock; it does not reserve on checkout or guarantee stock to a customer before staff confirmation.

Simulated online payments remain non-releasable. Do not promote this development payment flow to production or physically dispatch simulated orders. Account requests still pending; credit exposure verification, cross-session recovery, automatic checkout-time confirmation and enforcement of split dispatch are not implemented here.

Back up each environment and database before installation. Extract ZIP to a named folder. From the extracted patch directory:
TEST: rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.13_D3B.2B.1_README.md /Applications/MAMP/htdocs/cgs_test/
DEV after TEST acceptance: rsync -av app/ /Applications/MAMP/htdocs/cgs/app/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs/bin/ && rsync -av index.php RELEASE_0.5.13_D3B.2B.1_README.md /Applications/MAMP/htdocs/cgs/
Run from each app root: /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_0513d3b2b1.php
Expected 15 checks. No live database/PDF/browser tests were performed in the build environment. PHP 8.4 CLI syntax and focused pure PHP regressions passed.

Acceptance: new simulated online order with available stock; confirm as staff; verify reservations and physical counts unchanged; mixed/backorder order; competing orders for same SKU; bundle component demand; cancel before dispatch and verify reservation release; confirm ordinary quotation order and ensure existing behaviour; check simulated online order cannot be released for dispatch. Test only in local TEST/Dev. For failed confirmation inspect logs; transaction should roll back, including reservations and confirmation record.
