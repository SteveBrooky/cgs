# CGS 0.5.12.1-B2B

Incremental patch for accepted B2A (requires B1 migration 048 already applied). No new database migration. No configuration, images, dependencies or database contents included. No payment, delivery charge or order submission functionality is introduced.

## Changes
- Checkout progress navigation shows cart, customer details, addresses, confirmation and disabled future delivery/payment stages. Current stage is determined server-side. Signed-in customers do not repeat guest details. Returning to completed stages retains confirmed data; unchanged guest details do not reset addresses. Cart changes require address reconfirmation but retain the previous address details. Emptying the cart clears the checkout draft. Changing guest details invalidates the prior confirmed addresses. Unsaved keystrokes are not autosaved by navigation.
- Bulk supplier promotion freight/other costs start blank with zero placeholders; blank means zero for these two fields only. Retail/trade prices retain their existing validation and blank semantics. Added zero hints on new custom quotation costs/prices, new amendment price and uncounted physical stock; required fields still require a value. Actual saved zeroes and deliberate quantity defaults are unchanged. Existing A1 receipt and amendment placeholders retained.

## Install
Back up affected source first. From Downloads, extract into an explicit folder:

    cd ~/Downloads && mkdir -p CGS_0.5.12.1_B2B_Patch && unzip -o CGS_0.5.12.1_B2B_Patch.zip -d CGS_0.5.12.1_B2B_Patch

TEST:

    cd ~/Downloads/CGS_0.5.12.1_B2B_Patch && rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && rsync -av assets/ /Applications/MAMP/htdocs/cgs_test/assets/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.12.1_B2B_README.md /Applications/MAMP/htdocs/cgs_test/
    cd /Applications/MAMP/htdocs/cgs_test && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121b2b.php

DEV only after TEST acceptance and when Dev is at B2A:

    cd ~/Downloads/CGS_0.5.12.1_B2B_Patch && rsync -av app/ /Applications/MAMP/htdocs/cgs/app/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs/shop/ && rsync -av assets/ /Applications/MAMP/htdocs/cgs/assets/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs/bin/ && rsync -av index.php RELEASE_0.5.12.1_B2B_README.md /Applications/MAMP/htdocs/cgs/
    cd /Applications/MAMP/htdocs/cgs && /Applications/MAMP/bin/php/php8.3.28/bin/php bin/test_cgs_05121b2b.php

## Acceptance
Verify guest and registered progress, going back and forward after confirmation, changing cart quantities and reconfirming retained addresses, clearing cart, attempting direct access to confirmation without addresses, account creation and auto sign-in, saved address selection, supplier promotion with blank freight and explicit zero, and stock count zero vs uncounted stock. Check mobile layout. Verify saved prices, quantities and discounts remain unchanged. No live MySQL or browser tests performed in build environment.
