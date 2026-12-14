# CGS 0.5.9.5 – Secure account links

Requires 0.5.9.4 and migration 044 (corrected). No database migration or .htaccess change.

Verification and reset emails retain the existing #code= fragment URL format. The browser removes the fragment and submits the secret via a CSRF-protected POST. The server checks the digest, account status, purpose and expiry without consuming it. A validated link is retained in the shop session; the password form has no visible email or code fields and receives neither secret nor account identity from the browser. The final password submission retains the existing atomic reset or transactional activation checks. Successful reset invalidates prior authenticated sessions. Legacy staff activation still uses its existing code entry form. Existing unused verification and recovery links remain compatible. JavaScript is required and links must retain their fragment; if missing or expired, request another email and open the full link in a browser.

Acceptance: verify a new registration; reset an existing password; enter mismatching passwords then correct them; confirm no email or code entry is required; confirm clean URL, cart retained, old password valid before reset but not after; test expiry, reuse, wrong purpose and a second browser session invalidation. Check the outbox and diagnostics under Settings. Test expired/invalid links and signed-in link handling. Existing regression suites plus bin/test_shop_links_595.php use PDO doubles and source checks, not live MySQL or Safari. No mail delivered by tests.

Install in TEST first, then Dev after acceptance. Existing configuration remains unchanged.
