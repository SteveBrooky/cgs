# Release 0.5.13-D3C.5.1
Baseline D3C.4. No database migration: uses existing owner-scoped draft storage (058).

Staff can prepare a reviewed non-Cash-Sale draft for assisted sale, with a nominated contact email. Preparation saves an immutable-for-editing draft state, not a confirmed sales order. Return to editing clears the review; review again before preparing. Prepared sales are shown separately and explicitly not sent. No public endpoint, email, token, account invitation or payment functionality is enabled by this release. These require the subsequent authenticated customer-access and checkout stages. No automatic customer linking. No stock reservations, customer master changes or payment recording from preparation.

Draft discard is available from the home screen with revision, CSRF and confirmation controls. Standard-sized inline checkbox; browser script disables button until checked. Panel 2 displays unallocated physical stock beside quantities; colours update when quantity is typed. Availability refreshes on rendering; final validation remains required. The current direct-sale picker supports SKUs, not services. The entered quantity replaces rather than adds to the existing quantity for the same SKU.

Testing: 16 new mock PDO checks plus 533 existing PHP checks passed; PHP syntax and JavaScript syntax checked. Live MySQL and interactive browser testing not performed. Test first, then promote identical package to Dev after acceptance. Back up source before applying. Verify baseline and release checksums from the application directory. Migration count remains 58.
