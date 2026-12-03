# CGS 0.4.5.30 — Stage 4.7.6.1 delivery tracking presentation
Apply over 0.4.5.29. No migration; schema 040 unchanged.
Latest dispatch opens by default; older dispatches collapse. Each activity has its own expandable heading and status. Completed steps close, next pending step opens, and validation errors reopen the relevant dispatch and activity. Notification notes removed from the form; existing notes remain in history. Collection continues to omit courier and receipt confirmation. No inventory, payment or dispatch processing changes. Tracking POST now stores transient UI focus in the session only.

TEST: cd /Applications/MAMP/htdocs/cgs_test; unzip -o ~/Downloads/CGS_Stage4_7_6_1_Tracking_Panel.zip
Run with /Applications/MAMP/bin/php/php8.3.28/bin/php: bin/test_dispatch_tracking_panel.php and bin/test_dispatch_tracking.php; run existing regression suite. Browser acceptance: open order with multiple dispatches, save tracking, prepare email, confirm notification, confirm delivery, expand previous dispatch and audit history, verify collection and error reopening. No migration.
DEV after acceptance: cd /Applications/MAMP/htdocs/cgs; apply same ZIP and tests, then git status --short. Browser and live database checks remain local acceptance tasks.
