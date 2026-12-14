# CGS 0.5.12.1-C1.1
Requires installed C1 (migration 049). No new migration.
Settings panels independently collapse, initially closed except relevant save/error notices. Delivery checkboxes follow existing 22px native control styling. No business logic changes.
Back up affected files; extract ZIP into a dedicated folder. From that folder run for TEST:

    rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av assets/ /Applications/MAMP/htdocs/cgs_test/assets/ && rsync -av index.php /Applications/MAMP/htdocs/cgs_test/

After acceptance repeat with /Applications/MAMP/htdocs/cgs/ as destination root. Verify all panels toggle independently, checkbox labels toggle the controls, saved settings persist, and delivery save/error feedback is visible. PHP syntax and C1 calculation checks run; live browser/MySQL acceptance required.
