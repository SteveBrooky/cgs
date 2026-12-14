# CGS 0.5.13-D3C.5.3a — prepared order presentation and security allowlist

Incremental release against D3C.5.2. TEST first; Dev only after acceptance. This is not the stock reservation release. Offer review remains DEV/TEST-only, read-only, and non-reserving. No migration is included; expected migration count remains 59. No changes to order, payment, cart, account or allocation logic.

Changes: full-width responsive review, smaller heading, numeric column alignment, financial totals, responsive address blocks, optional details suppressed and NZ-formatted date (database server clock unchanged). Security installer now permits the exact shop/assisted.php path. Existing root .htaccess is never overwritten by extracting this ZIP. If its marked security block already exists, the installer refuses mismatches; retain local directives and ensure that its existing allowlist contains `|shop/index\.php|shop/assisted\.php|assets/`. Do not add broad PHP access or reinstall over existing local settings.

## Installation

Save ZIP in Downloads. Run these commands in Terminal for TEST:

```sh
cd /Applications/MAMP/htdocs/cgs_test
ZIP="$HOME/Downloads/CGS_0.5.13-D3C.5.3a_patch.zip"
P=$(mktemp -d)
unzip -q "$ZIP" -d "$P"
shasum -a 256 -c "$P/docs/D3C.5.3a-baseline.sha256"
```

Stop if any checksum differs. With CGS closed, back up source and database using your existing backup process. Then:

```sh
unzip -o "$ZIP"
shasum -a 256 -c docs/D3C.5.3a-release.sha256
PHP=$(find /Applications/MAMP/bin/php -path '*/bin/php' -type f | sort | tail -1)
"$PHP" bin/test_cgs_0513d3c53a.php
"$PHP" bin/test_cgs_0513d3c52.php
"$PHP" bin/test_security_foundation.php
grep -F 'shop/assisted\.php' .htaccess
```

If the grep finds no match, review the existing marked allowlist and add only the exact path described above. Verify assisted access, ordinary shop and blocked private paths via browser. Create a review link and check unauthenticated, wrong-account and correct-account behaviours, layout on desktop and phone, amounts and addresses, expiry and replacement. Confirm no stock is held. No production deployment.

## Dev promotion after TEST acceptance

Repeat baseline check and backup independently in `/Applications/MAMP/htdocs/cgs`, then repeat extraction, release checksum, PHP tests and local .htaccess check from that directory. Do not copy TEST configuration or database into Dev.

## Database checks (both environments)

Use your local MySQL credentials when prompted; the following assumes MAMP's port 8889, root user and existing database names. Adjust executable path/user if your configuration differs. Do not run a migration for this patch.

```sh
MYSQL=/Applications/MAMP/Library/bin/mysql80/bin/mysql
[ -x "$MYSQL" ] || MYSQL=/Applications/MAMP/Library/bin/mysql
for DB in cgs_test cgs; do
  "$MYSQL" -h 127.0.0.1 -P 8889 -u root -p "$DB" -e 'SELECT DATABASE() AS db, COUNT(*) AS applied, MAX(version) AS latest FROM schema_migrations;'
done
```

Expected each: 59, 059_assisted_sale_review_access.sql. Compare full migration lists before Git commit (not just counts):

```sh
for DB in cgs_test cgs; do
  "$MYSQL" -h 127.0.0.1 -P 8889 -u root -p -N "$DB" -e 'SELECT version FROM schema_migrations ORDER BY version;' > "/tmp/$DB-53a-migrations.txt" || break
  (cd "/Applications/MAMP/htdocs/$DB/database/migrations" && printf '%s\n' *.sql | LC_ALL=C sort) > "/tmp/$DB-53a-files.txt"
  diff -u "/tmp/$DB-53a-files.txt" "/tmp/$DB-53a-migrations.txt"
done
diff -u /tmp/cgs_test-53a-migrations.txt /tmp/cgs-53a-migrations.txt
cd /Applications/MAMP/htdocs/cgs
shasum -a 256 -c docs/D3C.5.3a-release.sha256
git status --short
git diff --check
```

Stop on discrepancies. Inspect git diff and stage only intended release files; do not stage environment credentials or local .htaccess changes. Verify the TEST release manifest independently too.

## Tests performed in packaging environment

21 new static/date/regex checks, 34 existing mock PDO and security contracts, 24 security foundation checks, changed PHP syntax checks. No live MySQL or Apache/browser testing: packaging runtime has PHP but lacks PDO MySQL and MySQL server. Baseline D3C.5.2 release manifest passed against reconstructed source. Local baseline may differ and must be checked. This patch is a deliberately smaller increment; the transactional reservations, offer issue/expiry/withdrawal, validity policy and cross-channel availability remain outstanding.
