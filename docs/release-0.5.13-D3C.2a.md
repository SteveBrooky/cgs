# CGS 0.5.13-D3C.2a — Guided Direct Sales Workspace UI refinements

Baseline: **0.5.13-D3C.2**. Incremental source-only follow-up patch. No database migrations. Do not copy configuration, uploads, vendor or database between environments.

## What changed
- **Panel 2 — selected item rows** now keep the SKU text, quantity field and update button on one row on desktop, with a compact update button sized to its content rather than stretching across the panel.
- **Panel 3 — stock availability and delivery** has been reorganised to reduce visual density and more closely match the sales order layout:
  - stock table retained at the top;
  - a cleaner “Order arrangement” section groups channel, fulfilment, delivery arrangement, PO and required date;
  - a separate “Customer and address details” section groups contact, billing and delivery address selectors;
  - the delivery arrangement selector now has more room and is no longer compressed into a narrow column.
- **Panel 4 — freight** continues to use the configured delivery-rate settings. Suggested freight still comes from `cgs_shop_delivery_settings` using postcode overrides, fallback rate and free-delivery threshold. For split delivery, each shipment is calculated separately and the two configured shipment charges are added together.
- **Panel 5 — review and payment** now shows review totals in a right-aligned table footer under the Net ex GST column, so Total ex GST, GST and Total line up visually with the line-item values.
- Added direct tests covering the compact selected-item row and aligned review totals.

## Files in this patch
- `app/direct_sales.php`
- `assets/sales.css`
- `bin/test_cgs_0513d3c2.php`
- `docs/D3C.2a-baseline.sha256`
- `docs/D3C.2a-release.sha256`
- `docs/D3C.2a-test-results.txt`
- `docs/release-0.5.13-D3C.2a.md`

## Install into TEST first
This patch is for a TEST or Dev tree already updated to **0.5.13-D3C.2**.

```sh
cd /Applications/MAMP/htdocs/cgs_test
PHP=/Applications/MAMP/bin/php/php8.3.28/bin/php
ZIP="$HOME/Downloads/CGS_0.5.13-D3C.2a_patch.zip"

grep -q 'Release 0.5.13-D3C.2' index.php || { echo 'Expected D3C.2 baseline already installed'; exit 1; }
PATCH_TMP=$(mktemp -d)
unzip -q "$ZIP" -d "$PATCH_TMP"
shasum -a 256 -c "$PATCH_TMP/docs/D3C.2a-baseline.sha256" || exit 1
BACKUP="$HOME/cgs_test_D3C2_$(date +%Y%m%d-%H%M%S).tar.gz"
tar -czf "$BACKUP" app/direct_sales.php assets/sales.css bin/test_cgs_0513d3c2.php
unzip -o "$ZIP" -d .
shasum -a 256 -c docs/D3C.2a-release.sha256
for f in app/direct_sales.php bin/test_cgs_0513d3c2.php; do "$PHP" -l "$f" || break; done
"$PHP" bin/test_cgs_0513d3c2.php
"$PHP" bin/test_cgs_0513d3c1a.php
"$PHP" bin/test_cgs_0513d3c1a_panels.php
"$PHP" bin/test_quotation_lines.php
```

## Promote to Dev after acceptance
```sh
cd /Applications/MAMP/htdocs/cgs
PHP=/Applications/MAMP/bin/php/php8.3.28/bin/php
ZIP="$HOME/Downloads/CGS_0.5.13-D3C.2a_patch.zip"

grep -q 'Release 0.5.13-D3C.2' index.php || { echo 'Expected D3C.2 baseline already installed'; exit 1; }
PATCH_TMP=$(mktemp -d)
unzip -q "$ZIP" -d "$PATCH_TMP"
shasum -a 256 -c "$PATCH_TMP/docs/D3C.2a-baseline.sha256" || exit 1
BACKUP="$HOME/cgs_D3C2_$(date +%Y%m%d-%H%M%S).tar.gz"
tar -czf "$BACKUP" app/direct_sales.php assets/sales.css bin/test_cgs_0513d3c2.php
unzip -o "$ZIP" -d .
shasum -a 256 -c docs/D3C.2a-release.sha256
for f in app/direct_sales.php bin/test_cgs_0513d3c2.php; do "$PHP" -l "$f" || break; done
"$PHP" bin/test_cgs_0513d3c2.php
```

## TEST focus for this refinement
1. Panel 2: confirm selected-item rows keep the description, quantity and compact update button aligned on one row on desktop.
2. Panel 3: confirm the delivery arrangement selector has sufficient width and the screen feels closer to the sales order form.
3. Panel 4: confirm the suggested freight still reflects your configured delivery rates and postcode logic.
4. Panel 5: confirm the review totals line up visually beneath the Net ex GST values.

## Verification limits
Build environment used CLI-only mock testing and no live browser session. Local acceptance in your TEST environment is still required before Dev promotion.
