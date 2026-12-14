# CGS 0.5.12.1-A1 — interim Package A patch
Baseline: supplied 0.5.12 source with checkout layout patch. No migration; existing JSON snapshots store purchaser details. This is not the complete 0.5.12.1 release.

## Install TEST
Back up the changed files first. Extract ZIP into a separate folder, then from that folder:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/
rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/
rsync -av index.php RELEASE_0.5.12.1_A1_README.md /Applications/MAMP/htdocs/cgs_test/
cd /Applications/MAMP/htdocs/cgs_test
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cash_sale_05121a1.php
```
## After acceptance, install Dev
From the same extracted folder, after backing up the changed Dev files:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs/app/
rsync -av bin/ /Applications/MAMP/htdocs/cgs/bin/
rsync -av index.php RELEASE_0.5.12.1_A1_README.md /Applications/MAMP/htdocs/cgs/
cd /Applications/MAMP/htdocs/cgs
/Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cash_sale_05121a1.php
```
Do not use --delete. Configuration, uploads, checkout, and databases are untouched by installation. No migration command needed.

## Acceptance checks
1. Open existing Cash Sale draft; expand Customer and quotation details, enter purchaser name and email or phone, save. Issue a profitable valid quotation; review and acknowledge any ordinary warnings. Preview and PDF should identify the purchaser. Create a second cash quote and verify no shared purchaser details appear.
2. Missing purchaser name or both contact methods should block issue. Normal customer validation remains intact. Protected Cash Sale master remains unchanged. Accept issued cash quotation and convert to order: purchaser fields should be prefilled; complete billing and delivery addresses (delivery only), select fulfilment, confirm. If addresses change, acknowledge and provide agreement notes. Existing price, payment and stock controls are unchanged.
3. Partial goods receipt: empty inputs show placeholder zero; enter quantity in one line only. Blanks count as zero. Empty-only partial receipt and over-receipt still reject. Full receipt works as before.
4. New amendment line discount placeholder zero; blank means no discount. Existing saved numeric values and deliberate defaults remain unchanged.

## Limits
PHP CLI 8.4 syntax and targeted unit tests passed in the build environment. No live MySQL/MAMP browser testing. Purchaser-based register search, broader numeric consistency, further staff refinements, and Packages B/C remain outstanding. Cash Sale order conversion retains existing complete billing address requirement; changing addresses on later order amendments is not implemented here. No changes to Stripe or online order submission.
