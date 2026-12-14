# CGS 0.5.12.1-C1 — staff delivery configuration
Requires accepted B2B (including migration 048). Back up each environment's source and database before installing. Extract ZIP into a dedicated folder. Copy only included files; preserve config, uploads, Git and databases. No deletions.

From extracted folder, for TEST:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av database/migrations/ /Applications/MAMP/htdocs/cgs_test/database/migrations/ && rsync -av index.php RELEASE_0.5.12.1_C1_README.md /Applications/MAMP/htdocs/cgs_test/ && (cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/migrate.php && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121c1.php)
```
After acceptance, for Dev:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs/app/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs/bin/ && rsync -av database/migrations/ /Applications/MAMP/htdocs/cgs/database/migrations/ && rsync -av index.php RELEASE_0.5.12.1_C1_README.md /Applications/MAMP/htdocs/cgs/ && (cd /Applications/MAMP/htdocs/cgs && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/migrate.php && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121c1.php)
```
Settings > Online delivery settings (system administrator). No rates or methods enabled initially. Configure nationwide rate or postcode overrides, free threshold, collection and split dispatch. All amounts exclude GST. Longest matching postcode prefix wins. Threshold per shipment. No public checkout integration, weight pricing or existing order changes yet. C2 will implement delivery selection and totals. Verify save/reload, permissions, invalid inputs, leading-zero prefixes, and explicit zero vs blank. PHP 8.4 syntax and 21 pure calculation/validation checks passed; no live MySQL or browser tests performed. If migration fails, stop and inspect before retrying.
