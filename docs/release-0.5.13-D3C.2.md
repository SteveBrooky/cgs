# CGS 0.5.13-D3C.2 — Guided Direct Sales Workspace

Baseline: 0.5.13-D3C.1a, verified against supplied Archive 2.zip. Incremental source-only release. No new database migrations; existing migrations through 057 (including direct sale unique key) required. Do not copy configuration, uploads, vendor or database between environments. Existing session-only direct sale drafts are not persistent; finish or discard any active sale before updating.

## Implemented
- Five native expandable panels with server-side progression and completed summaries.
- Customer type-ahead via existing authenticated sales search, dedicated Cash Sale, credit and pricing entitlement. Cash sale details remain transaction-specific. Default registered contact and billing/delivery addresses are offered, not silently confirmed.
- Shared quotation category/product/SKU picker query and quantity validator, multiple SKU lines, whole quantities, explicit quantity replacement/removal. Scope is existing SKU direct-sales foundation; bundles/services/custom lines remain in quotation workflow.
- Stock assessment from actual available warehouse stock less existing allocations; complete delivery, split delivery if both available and outstanding, or collection when complete.
- Suggested freight from existing online delivery configuration (postcode overrides, fallback and free threshold), calculated per shipment for split delivery. Manual agreed total allowed; no live carrier quote. Staff can agree delivery arrangements independently of public shop option toggles. No rate means explicit manual entry; collection fixed at zero.
- Review terms, pricing, tax and total; server-side stock/customer/pricing comparison and explicit final confirmation. Any saved product/delivery/freight edit invalidates downstream review. Confirmation uses existing direct-sale transaction, confirmation PDF, stock allocation, unique key and audit. Redirect to existing Delivery workspace without creating a payment event. Payment terms remain prepay or approved account; richer payment options deferred to D3C.3.
- Session-based preparation only; no new persistence, no customer checkout links. The shared pricing/delivery functions and staged draft state provide a basis for later assisted sales; customer-facing security/identity/checkout must be separately implemented.

## Install: TEST first, then Dev only after acceptance
Download ZIP to ~/Downloads. Back up source and database using your established local process. Commands below also make a source-only backup of overwritten files (config is untouched). Stop if the baseline version or checksum verification fails. Run each block separately.

```sh
cd /Applications/MAMP/htdocs/cgs_test
PHP=/Applications/MAMP/bin/php/php8.3.28/bin/php
ZIP="$HOME/Downloads/CGS_0.5.13-D3C.2_patch.zip"
grep -q 'Release 0.5.13-D3C.1a' index.php || { echo 'Wrong baseline'; exit 1; }
PATCH_TMP=$(mktemp -d)
unzip -q "$ZIP" -d "$PATCH_TMP"
shasum -a 256 -c "$PATCH_TMP/docs/D3C.2-baseline.sha256" || exit 1
BACKUP="$HOME/cgs_test_D3C1a_$(date +%Y%m%d-%H%M%S).tar.gz"
tar -czf "$BACKUP" index.php app/direct_sales.php app/sales.php app/quotation_lines.php assets/customer_picker.js assets/sales.css
unzip -o "$ZIP" -d .
shasum -a 256 -c docs/D3C.2-release.sha256
for f in index.php app/direct_sales.php app/sales.php app/quotation_lines.php bin/test_cgs_0513d3c2.php; do "$PHP" -l "$f" || break; done
"$PHP" bin/test_cgs_0513d3c2.php
"$PHP" bin/test_cgs_0513d3c1a.php
"$PHP" bin/test_cgs_0513d3c1a_panels.php
"$PHP" bin/test_quotation_lines.php
"$PHP" bin/test_release_authorisation.php
```

After accepting TEST, repeat the block with `/Applications/MAMP/htdocs/cgs` and backup filename `cgs_D3C1a_...`. Do not run live fixture tests against Dev. No migration command needed for this release. If either environment is not on the supplied baseline, reconcile before installing. A source rollback restores the archive via `tar -xzf "$BACKUP" -C /Applications/MAMP/htdocs/cgs_test` (or Dev as appropriate); newly created test/docs files may be removed. Rolling back source does not undo actual sales created during testing.

## TEST browser acceptance (not performed in build environment)
1. Sales > New direct sale. Search by customer name/code without submitting; verify active results, Cash Sale button, standard search fallback. Choose account customer; check available credit. Also check ordinary quotation customer picker is unchanged.
2. Filter by category and product, enter quantities for multiple SKU rows and add. Update/remove a row; verify selected items and whole-number validation. Confirm products, check panel 2 collapses and 3 opens.
3. Check stock with mixed availability, all in stock and no stock; verify split rejected when not applicable. Confirm contact and addresses, required date, PO, complete/split/collection choice. Check Cash Sale purchaser remains distinct from shared customer.
4. Check configured postcode freight, split freight, override and zero collection; missing rate requires explicit entry. Confirm freight and verify totals/GST.
5. Select prepay, review, confirm customer agreement and submit. Verify one confirmed order, PDF, direct sale source and correct allocation; no payment event. Delivery opens directly and release remains subject to existing controls. Repeat approved account within available credit; verify insufficient or held credit blocks account review. Check complete/split release behaviour.
6. Reopen earlier panel and save changes; ensure downstream review disappears. Alter stock in separate TEST session after review; confirmation must reject changed snapshot. Double submit final confirmation: at most one order. Verify unauthorized staff cannot open or post sales; ordinary quotation/SKU filters still work.
7. Verify no environment-specific configuration changed. Confirm database 057 already applied. Only after acceptance promote identical ZIP to Dev and recheck safe workflows.

## Roadmap retained
D3C.2 guided direct sales; D3C.3 enhanced payment options and Delivery handover; D3C.4 persistent staff sales drafts; D3C.5 customer-facing assisted sales and secure checkout links; D4 customer acknowledgements and order history; D5 Stripe; D6 Xero; D7 management reporting; D8 production readiness.

## Carpark retained
Mandatory before go-live: registration recovery and integrity for pending, expired, interrupted or inconsistent online accounts, secure verification/resend/resume, clear customer feedback, back-office visibility/filter; never automatically link registration to existing customer. Preserve unsaved guest checkout address/contact input during mid-checkout registration in secure server-side temporary storage; restore for explicit confirmation. Other retained backlog includes supplier merged-image range association while preserving manual links, user-supplied product images, registered customer invitation/user management, and deferred 4.7.5 work. Existing project documentation not overwritten.

## Verification limitations
PHP 8.4 CLI in build environment, not local MAMP 8.3.28; no MySQL server/PDO MySQL, browser or Composer vendor directory supplied. Mock and syntax checks are not live end-to-end acceptance. See D3C.2-test-results.txt. Existing supplier import/image tests require Composer vendor dependencies; supplier updates requires mbstring; live DB fixture scripts intentionally not run. Final PDF generation and transactional insert/handover need local acceptance with vendor dependencies and TEST database.
