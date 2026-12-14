# CGS 0.5.13-D3C.5.2 — secure assisted-sale review preview

Baseline: accepted 0.5.13-D3C.5.1a. TEST first; only promote after acceptance. No configuration changes.

## Scope and safety boundary

This release is a DEV/TEST-only review preview for an already verified, active shop account explicitly linked to the exact customer and nominated contact. It creates no customer invitations or automated emails, stock reservations, confirmed sales orders, allocations, procurement or payment. Live offer sending must not be enabled before reservation and checkout integration. The controlled invitation/activation path for existing contacts without online accounts remains to be implemented; normal registration must not automatically associate existing customer records.

Migration 059_assisted_sale_review_access.sql creates a dedicated access table. It stores a SHA-256 digest, draft revision, exact account/customer/contact IDs, expiry and an allowlisted customer-facing snapshot. An edit changes the draft revision and thereby invalidates previous access; discarding the draft cascades deletion; explicit revocation or replacement removes the previous link. Links expire after 48 hours (database clock). No raw token is persisted to the database; the staff session holds a short-lived one-display link. Token travels as a URL fragment and is posted through the existing shop CSRF mechanism. The current account, customer, contact, login version and draft revision are checked for each read. The public preview is disabled outside dev/test. Production least-privilege grants and an independent security review are future release gates.

## Install

Use baseline and release SHA256 manifests before and after extracting the ZIP. Take source and database backups. Run bin/migrate.php only against the verified target local environment. Expect 59 registered migrations after install, including 059. Do not manually mark a migration applied without verifying its actual table definition. If migration fails, inspect and reconcile before retrying.

## TEST acceptance

1. Choose a customer contact with an existing active, verified shop account explicitly linked to that contact. Prepare an assisted sale. Create test review link on the prepared sale screen. Copy/open it in a private browser window; no email is sent. The nominated account's verified login email is shown only to staff.
2. Without login, verify no order details/prices appear. Sign in as the nominated contact and confirm the order review appears. If the shop requires cart or interrupted payment recovery first, complete that existing workflow and return via My account > Return to prepared order review. Normal saved-cart/login rules still apply; the review route does not replace the cart.
3. In a separate private session, sign in as a different customer or a different contact of the same customer. Confirm no information is disclosed even when the link is valid. A wrong-account visitor can sign out and reopen the link.
4. Compare customer-facing descriptions, quantities, agreed prices, GST, freight, addresses, delivery preference and total to the staff review. Verify cost, margin, credit limits, supplier data and internal notes are absent. Availability is the reviewed snapshot only, explicitly not a hold.
5. Generate a replacement link and verify the previous link fails. Revoke a link and verify failure. Edit a prepared draft and verify previous link failure. Discard a draft and verify its link fails. Check expiration with a separate TEST-only fixture or after expiry; never alter production records.
6. A contact without an eligible online account must be refused. No automatic account creation or matching is permitted. Verify ordinary direct sales, staff drafts, shop login, saved cart and checkout remain operational.
7. Verify that no order/payment/stock allocation was created by the preview. Test production refusal in an isolated deployment review before go-live.

## Tests

Run bin/test_cgs_0513d3c52.php and the existing direct sale, sales management and shop account/checkout/security regression scripts. The 34 new checks use PDO doubles and source contracts; no live MySQL or full browser login test was performed. See installation instructions in the conversation for local regression commands.

## Next

Implement the controlled account invitation path, then transactional offer stock reservations and expiry/withdrawal/reissue, before enabling customer emails and payment. On sending a real offer, hold only available physical stock, retain agreed split/complete delivery and release on expiry/withdrawal. On verified payment or valid approved credit, atomically convert the held quantity to order allocation and hand off to the established fulfilment process. The 48-hour configurable validity policy for actual offers is not yet implemented.
