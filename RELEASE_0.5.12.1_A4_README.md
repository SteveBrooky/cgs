# CGS 0.5.12.1-A4
Incremental patch for accepted A3. No migrations. Self-service registration signs in automatically after successful email verification and password creation; session ID is renewed, auth version increment respected, existing checkout resume mechanism used. Existing password reset and staff invitation flows unchanged. Address and confirmation actions share the existing responsive checkout-actions layout. Same browser session needed to retain checkout data. No payment or order submission changes.

Extract into a fresh folder CGS_0.5.12.1_A4_Patch in Downloads. Back up affected files. Run from that folder:

    rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.12.1_A4_README.md /Applications/MAMP/htdocs/cgs_test/

Test: /Applications/MAMP/bin/php/php8.3.28/bin/php /Applications/MAMP/htdocs/cgs_test/bin/test_cgs_05121a4.php

After acceptance, repeat the rsync command with /cgs/ replacing /cgs_test/ (Dev must already be at A3). Repeat test with /cgs/ path.

Acceptance: use a fresh email, register from checkout addresses, open verification link in same browser, set password, confirm automatic authenticated checkout and retained cart/address fields. Repeat from confirmed addresses and standalone registration. Check invalid/expired verification does not sign in. Check desktop action alignment and mobile stacking. Live MySQL, mail and browser tests not performed in build environment.
