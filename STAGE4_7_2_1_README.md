# CGS 0.4.5.26 — Stage 4.7.2 acceptance refinements
Requires 0.4.5.25 and migration 038. No new migration.

- Record payment defaults to outstanding balance (additional payment, not cumulative). Edit for partial payment. Separate Correct verified total form replaces cumulative evidence. Notes optional for both; reference/date/method and confirmation remain required. Release/hold reasons remain required.
- Sales authorisation can reserve missing stock as part of the same transaction. Only active warehouse SKUs with sufficient unreserved physical stock qualify. Existing allocation writer lock order is retained (order then sorted SKU, stock level and allocation rows). Customer and order checks, payment, production and delivery checks remain. Allocation audit entries are recorded, no physical stock deducted. Existing authorisation is ineffective while allocation is incomplete. No automatic unallocation when payment is corrected or a hold is placed.
- Confirmation checkboxes use native 22px controls and inline labels; shared stylesheet cache version bumped.

Apply the zip to cgs_test first, then cgs after acceptance. Run with MAMP PHP 8.3.28: bin/test_release_authorisation.php (37), bin/test_fulfilment.php (31), bin/test_goods_receipts.php (22), plus the existing regression suite. No migration required.

Local browser/DB acceptance: order total $100, record $40 with blank notes; next payment defaults to $60; record $60, then verify $100 total; correct total to $40, verify blocked. Try stale duplicate submissions. Confirm Sales can authorise a fully paid ordinary warehouse order with no reservation and sufficient free stock; verify audit and reservation, no physical stock change. Repeat with partial reservation. Try stock already reserved for another customer, verify blocked and no changes. Verify a stock change between page load and submit blocks release when insufficient; multi-SKU shortage must not leave partial changes. Confirm holds and production blockers still apply. Check checkbox layout in Safari. Run full regression suite and browser smoke test before promotion.

Logic tests and PHP lint run in build environment; live database transactions and visual appearance require local acceptance. No configuration, database data or applied migration files included.
