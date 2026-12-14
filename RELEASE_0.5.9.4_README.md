# CGS 0.5.9.4 — Customer workspace consolidation
Requires 0.5.9.3 and successfully applied migrations 042–044 (including the corrected 044). No new migration, no configuration changes. Back up before applying. Extract at application root.

- Customers is the operational workspace. Old Online accounts route/menu removed.
- Customer search includes contact names and emails, with primary/first active contact displayed in the register. Pricing, payment/credit, online registration, existing type and status filters combine and persist across pages. Online registration means a linked login record exists, even if disabled; contact details show its actual status and verification state.
- Approved credit filter uses approval, active status, positive limit, terms and no hold. This is not a check of available credit/balance. Deposit arrangements remain selectable.
- Customer overview links directly to the existing new-quotation flow for non-inactive customers. Contact edit workspace has collapsible online details and administrator-only emergency suspension (clears credentials and tokens, invalidates sessions, preserves master/history). No new invitation/linking functions.
- Settings (system administrator) contains email diagnostics, latest email events and a limited emergency-only panel for pending/legacy registrations with no linked contact. Public registration and login logic are unchanged.

Test: php bin/test_customer_workspace_594.php plus existing six shop/security tests. PHP lint and unit/source checks are not live MySQL or Safari tests. Confirm filtering, pagination, customer selection and quotation, restricted settings and POST permissions, registration, login/recovery, and suspension with a disposable test account before updating Dev. Do not suspend an account you need to continue using; reactivation is not implemented.
