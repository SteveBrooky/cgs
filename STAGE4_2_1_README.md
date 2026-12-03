# CGS Stage 4.2.1 – quotation builder usability
Prerequisite: Stage 4.2 and migration 017. No new migration.
- Empty catalogue picker on initial entry. Select type, then parent product (optional category/name filter), or use direct SKU search. Only matching active variants appear. Bundles/services appear only after choosing their type.
- Enter quantities against several items and add them in one atomic transaction. Blank/zero quantities are ignored. Up to 100 results per page and 500 lines per quotation. Existing pricing snapshots, access checks and row version checks retained.
- All newly added or edited quantities must be positive whole numbers; per-order services must equal one. Existing fractional quantities are retained and displayed without rounding; manually correct them if required. Monetary values can still contain decimals.
- Customer details collapsed for existing drafts; quotation lines remain visible. Release label 0.4.2.1.
- Test: php bin/test_quotation_lines.php (26 checks). PHP and JS syntax checked. Live MySQL/browser acceptance not performed. Product thumbnail enhancement deferred.
