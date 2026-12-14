CGS 0.5.12.1-B2A — checkout address book
Requires accepted B1, including migration 048. No new migration.
Extract into its own folder. Back up target source and database before installing.
From extracted folder, for TEST:
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && rsync -av assets/ /Applications/MAMP/htdocs/cgs_test/assets/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.12.1_B2A_README.md /Applications/MAMP/htdocs/cgs_test/
After acceptance repeat replacing cgs_test with cgs (Dev must be at B1).
In each environment run /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121b2a.php from the application root.
First address per purpose is saved automatically; subsequent new addresses can be saved or used only for this purchase. Default selection is optional for subsequent new addresses. Same billing and delivery share an address record when identical. Saved addresses with missing required checkout fields must be corrected in My Account first or entered anew. No orders or stock reservations are created.
Test first address, default selection, alternate/new address, opt-out, duplicate prevention, separate billing, guest registration and automatic sign-in, My Account and staff customer addresses, checkout resume, guest isolation. No live MySQL test was performed in the development environment. Remaining numeric input review and full progress navigation are deferred.
