CGS 0.5.13-D3B.2B.2d — Credit history
Requires D3B.2B.2c. No migration. Back up affected files. Extract into a dedicated folder and rsync app/, assets/ and index.php plus this README to cgs_test; after acceptance repeat for cgs. No configuration or database changes.
External stylesheet fixes alignment under existing CSP; versioned CSS URL avoids stale caches. History lists all payment events (cumulative total and signed movement), including cancelled account orders. Cancelled orders retain original value and verified payment evidence but zero outstanding commitment. Refunds are not automated. Credit calculation unchanged.
Tests: PHP lint, 17 existing reconciliation checks, payment movement check. Live database and browser acceptance required.
