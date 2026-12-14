# CGS 0.5.12.1-C2
Requires accepted C1.1 and migrations 048/049. No new migration. Backup changed source files. Copy only the files in this archive to TEST, test, then repeat for Dev. From extracted patch directory:

    rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && rsync -av assets/ /Applications/MAMP/htdocs/cgs_test/assets/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.12.1_C2_README.md /Applications/MAMP/htdocs/cgs_test/

    cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121c2.php

For Dev after acceptance, replace cgs_test with cgs in both commands. Configure delivery separately in each database. If dedicated shop DB credentials are used, the shop DB user needs SELECT on cgs_shop_delivery_settings (no write grant). Do not copy TEST data to Dev.

Confirm addresses then Continue to delivery. Complete courier is default when offered; split courier only for mixed availability and enabled settings. Collection is complete-order only. Freight and thresholds calculated per shipment; whole bundles are indivisible. Each option shows order total including GST; confirm to see itemised totals. Changes in stock, cart, address or charge invalidate old confirmation. No stock reservations, payment, actual order, or fulfilment changes. No live courier quotes, weight-based rates or split collection. Live browser/DB validation required.

B2B regression expectation updated: delivery now reachable, payment remains locked.
