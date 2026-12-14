# CGS 0.5.13-D3A.2 — Purchase review presentation
Baseline: accepted D3A.1. Presentation only: centered success heading and icon, explicit simulated payment badge, aligned summary and discreet lock footer. No change to authorisation, ownership, cart or session logic. Pending account requests remain pending in the existing payment screen; only authorised purchases use the success view. No migration or configuration change. No order has been created yet.

Extract into a dedicated directory and back up the four changed files. From that directory:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && \
rsync -av assets/ /Applications/MAMP/htdocs/cgs_test/assets/ && \
rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && \
rsync -av index.php RELEASE_0.5.13_D3A.2_README.md /Applications/MAMP/htdocs/cgs_test/
```
After TEST acceptance repeat with cgs instead of cgs_test (Dev must be at D3A.1). Verify success page, simulated label, totals, no editable checkout links, sign-out and new purchase. PHP 8.4 lint and 111 existing regression checks passed; browser and live MySQL testing not performed.
