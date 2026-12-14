# CGS 0.5.13-D3B.2B.3b — Guided delivery workflow and operational queues
Baseline: 0.5.13-D3B.2B.3a. Back up before overlaying app/, assets/, bin/ and index.php. No migration. Test locally before Dev.

Delivery register: four prominent counted filters, existing filters retained. Ready for release uses live release checks, including stock allocatable on release. Ready for dispatch requires valid authorisation and allocation. Stock queues use confirmed demand, free stock, outstanding issued POs net of accepted receipts, and required-date/order-ID priority. Purchase-required takes precedence over waiting-stock if both apply; split orders may also appear in a release or dispatch queue. These are planning estimates, not stock reservations. Incomplete global demand suppresses stock queue counts and displays a warning. No changes to transaction permissions: Sales authorises, Delivery/Operations dispatch; a user with both roles can perform both.

Order workspace: guided progress and next-action link opens the relevant existing collapsible panel. No action is committed by the guide. Existing payment, release, split dispatch and completion rules unchanged. Delivery tracking remains a review step, not a new completion requirement.

Test: php bin/test_cgs_0513d3b3b.php (20 checks); 280 existing checks passed. PHP syntax and JS syntax validated. No live database or visual browser tests. Check counts, stock priority, split orders, holds, roles, tracking and completion locally. Assess performance on larger datasets; queue calculation uses existing per-order assessments.
