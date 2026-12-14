# CGS 0.5.9.3 — independent retail registration
Requires 0.5.9.2 and corrected migration 044. No new migration. Keep local configuration unchanged.
- Each newly verified registration creates its own retail/prepaid customer and primary contact, even if the organisation name or contact email exists in a different customer record. Duplicate login emails remain protected by the existing unique account key.
- Existing links and passwords remain unchanged. Legacy verified active accounts with neither customer nor contact get their own new retail customer on their next successful sign-in. Partially linked or unverified legacy accounts are not reassigned automatically.
- Staff cannot link or invite accounts through Online accounts. System admin emergency suspension remains; no self-service unsuspension is included. Existing previously issued activation codes are retained for compatibility.
- Credit indication now requires an active primary contact, active customer, approved account terms, positive limit and no hold. The old per-contact flag remains in the database for future development, but is not used for this indication. Actual checkout credit balance and order enforcement are not implemented.
- Sales Manager > New quotation now searches customer names/codes as you type. Existing search submit remains as fallback. Results use the existing authorised staff front controller; no public customer search.
- No guest checkout, saved addresses, customer user management, commercial applications, direct order entry or actual email delivery changes in this patch.
Tests: six CLI suites 237 checks (69 accounts, 23 email, 46 cart, 45 product, 30 catalogue, 24 security). PHP syntax and JS syntax checked. PDO MySQL unavailable in build environment; database and browser acceptance required.
