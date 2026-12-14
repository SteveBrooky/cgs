# CGS 0.5.13-D3C.5.3b — offer management and temporary stock reservations

Incremental patch against 0.5.13-D3C.5.3a. TEST first, Dev following acceptance. Do not deploy to production. This release issues offers, not orders or payments. Customer confirmation/payment, reservation conversion and Delivery handover remain D3C.5.4. Existing carpark and security controls remain in force.

## Behaviour
- A prepared draft has no holds. Issue an offer to the verified customer account to reserve only the agreed ready quantity; agreed backorder and complete/split delivery instructions remain in the offer. If ready stock has reduced since review, issue fails without silently changing the agreement or destroying an existing offer. Re-review stock/delivery and agree changes with the customer.
- Confirmed allocations and active offer holds reduce free stock together. Same per-SKU variant locking protocol for offer issue and confirmed allocations. No physical deduction on issue; actual physical stock changes remain inventory/dispatch operations. Supply planning sees stock net of offer holds; offer backorders are not confirmed demand or automatic purchase orders.
- Default 48 hours. Staff can override 1–720 whole hours when issuing/replacing. To change the environment default, add optional `'assisted_offer_hours' => 48,` to that environment's existing `config/local.php` array (do not replace or commit the file). UTC expiry; display in NZ local time. Expired offers immediately stop counting against stock; no cron required. Historical expired rows remain until replacement, withdrawal or draft removal. Legacy pre-reservation review links need reissue and do not hold stock.
- Replacement is transactional, replaces the token, and recalculates holds excluding its own previous holds. Withdraw/edit/discard invalidates the previous link and releases its holds. Editing requires re-review before issuing. Correct-account login remains mandatory and the normal shop cart remains separate. Copy the link to send manually. No customer confirmation button/payment at this stage.
- Existing online checkout/payment semantics are unchanged: confirmed allocation is capped at remaining available stock, including offer holds. A previously authorised ordinary online checkout can become stale and leave unallocated demand under the existing recovery workflow; this patch does not change that payment recovery flow.

## TEST installation
Save ZIP to Downloads; MAMP MySQL running, no concurrent CGS activity during install. Run in Terminal:

```sh
cd /Applications/MAMP/htdocs/cgs_test
ZIP="$HOME/Downloads/CGS_0.5.13-D3C.5.3b_patch.zip"
P=$(mktemp -d)
unzip -q "$ZIP" -d "$P"
PHP=$(find /Applications/MAMP/bin/php -path '*/bin/php' -type f | sort | tail -1)
shasum -a 256 -c "$P/docs/D3C.5.3b-baseline.sha256"
"$PHP" "$P/bin/verify_cgs_0513d3c53b.php" --before "$PWD"
grep -F 'shop/assisted\.php' .htaccess
```

Stop on any error or unexpected count: must be D3C.5.3a and 59 migrations (files and database names exactly match). If .htaccess is missing the exact path, correct only the existing marked allowlist: `|shop/index\.php|shop/assisted\.php|assets/`. Preserve local directives. This patch never replaces .htaccess or configuration. Before installation close CGS tabs and stop other writers; take your usual complete source and database backups. Do not proceed if backup fails.

```sh
unzip -o "$ZIP"
shasum -a 256 -c docs/D3C.5.3b-release.sha256
"$PHP" bin/migrate.php
"$PHP" bin/verify_cgs_0513d3c53b.php --after
"$PHP" bin/test_cgs_0513d3c53b.php
"$PHP" bin/test_cgs_0513d3c52.php
"$PHP" bin/test_cgs_0513d3c53a.php
"$PHP" bin/test_stock_allocation.php
"$PHP" bin/test_security_foundation.php
```

Stop at any failed command. Migration 060 creates one InnoDB table; after install expect 60 migrations and zero inconsistent reservation rows/overallocated SKUs. MySQL DDL may commit independently; if migration fails, do not retry blindly. Inspect schema/history or restore the source AND database backup together before retrying. Do not simply downgrade PHP while leaving a different schema.

## TEST acceptance (live MySQL and browser required)
Use disposable test customers, verified accounts, draft(s), and SKU(s). No actual payment.
1. Warehouse stock 5, confirmed allocations 3. Prepare assisted offer qty 4 (ready 2/backorder 2, agreed split or complete). Draft itself holds zero. Issue at default 48 hours. Available becomes zero across catalogue/shop product/cart/direct sales/inventory and manual allocation; physical remains 5, confirmed allocations remain 3. Verify existing order can dispatch allocated stock without consuming hold. Check both complete and split arrangements and agreed freight/total. All-backorder offer is also valid with zero physical hold.
2. Prepare a competing draft before issuing first offer. Try issuing both in separate staff sessions concurrently (use distinct drafts). Combined active holds + confirmed allocations must not exceed physical. One fails if both compete for the same last units. Existing offer survives a failed replacement. Attempt manual allocation and new online/direct sale against held stock. No new confirmed order or payment merely from issuing. Run read-only verifier again.
3. Customer link: anonymous login required, wrong verified account denied, correct account sees exact agreed details, reservation/expiry and existing 5.3a formatting. Normal cart unchanged. Private paths remain blocked. No confirmation/payment action.
4. Replace link: old link rejected immediately; quantity held once only. Test withdrawal; availability immediately returns, link rejected. Edit/discard also releases and invalidates. Reissue after reviewing changes. Receive extra units after issue: existing agreed backorder remains unchanged until revised.
5. Expiry: issue with one-hour validity in TEST, check before and after expiry (no cron). After expiry offer read denied, held units free, expired status visible, new offer possible. For an isolated disposable TEST offer only, alternatively set both its access and reservation expiry into past in one transaction using staff DB tools, then verify. Do not change system clock or unrelated rows. Run verifier again. Confirm no payment or confirmed order from offer alone.
6. Smoke-test existing direct sale, ordinary shop, fulfilment, dispatch, inventory and procurement screens. Verify no unexpected exceptions, and confirm checkout recovery behaviour if availability changes after a checkout snapshot. Inspect security and PHP logs. TEST acceptance requires all gates passed before Dev promotion.

## Dev promotion (only after TEST accepted)
Independent backup and preflight, do not copy TEST database/configuration to Dev. Use same ZIP:

```sh
cd /Applications/MAMP/htdocs/cgs
ZIP="$HOME/Downloads/CGS_0.5.13-D3C.5.3b_patch.zip"
P=$(mktemp -d)
unzip -q "$ZIP" -d "$P"
PHP=$(find /Applications/MAMP/bin/php -path '*/bin/php' -type f | sort | tail -1)
shasum -a 256 -c "$P/docs/D3C.5.3b-baseline.sha256"
"$PHP" "$P/bin/verify_cgs_0513d3c53b.php" --before "$PWD"
grep -F 'shop/assisted\.php' .htaccess
```

Stop on discrepancy. Back up Dev source and database with no concurrent writers. Then:

```sh
unzip -o "$ZIP"
shasum -a 256 -c docs/D3C.5.3b-release.sha256
"$PHP" bin/migrate.php
"$PHP" bin/verify_cgs_0513d3c53b.php --after
"$PHP" bin/test_cgs_0513d3c53b.php
"$PHP" bin/test_security_foundation.php
```

## Database and source synchronisation before Git
MAMP MySQL must be running. Verify both releases and compare the complete migration history/file hashes and table schema fingerprints, ignoring only table AUTO_INCREMENT counters. This does not compare data, nor should it.

```sh
PHP=$(find /Applications/MAMP/bin/php -path '*/bin/php' -type f | sort | tail -1)
for DB in cgs_test cgs; do
  (cd "/Applications/MAMP/htdocs/$DB" && shasum -a 256 -c docs/D3C.5.3b-release.sha256 && "$PHP" bin/verify_cgs_0513d3c53b.php --after > "/tmp/$DB-53b-verify.txt") || break
  cat "/tmp/$DB-53b-verify.txt"
done
# Only proceed if both verification runs succeeded in this invocation.
diff -u <(grep -E '^(release|migrations|latest|migration_sha256|schema_sha256)=' /tmp/cgs_test-53b-verify.txt) <(grep -E '^(release|migrations|latest|migration_sha256|schema_sha256)=' /tmp/cgs-53b-verify.txt)
cd /Applications/MAMP/htdocs/cgs
git status --short
git diff --check
```

Stop on differences. Inspect source changes outside the release manifests using your usual source sync procedure. Do not commit until both environments are synced. Stage intended release paths only, not local configuration, credentials, .htaccess, database dumps or logs. No automatic Git commit.

## Packaging test limitations
See `docs/D3C.5.3b-test-results.txt` for exact 35 passing script runs. 65 new offer tests use mock PDO and source checks. PHP lint passed on payload PHP. Actual MySQL/Apache unavailable in packaging runtime: migration execution, real isolation/locking, real browser and integration tests are pending TEST. Read-only verifier itself was syntax checked but not executed against a live database. No claim of production acceptance.
