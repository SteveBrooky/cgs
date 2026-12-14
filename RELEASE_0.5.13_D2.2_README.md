# CGS 0.5.13-D2.2
Requires accepted D2.1. Presentation-only checkout changes: native 22px radio controls, shared action rows, right-aligned totals, CSS cache version. Buttons wrap on narrow screens. No migration or configuration changes.
Extract ZIP to a dedicated folder. Back up changed files. From the extracted folder, for TEST run:
```
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av assets/ /Applications/MAMP/htdocs/cgs_test/assets/ && rsync -av shop/ /Applications/MAMP/htdocs/cgs_test/shop/ && rsync -av index.php RELEASE_0.5.13_D2.2_README.md /Applications/MAMP/htdocs/cgs_test/
```
After acceptance, run identical commands replacing cgs_test with cgs. Test payment selection, all simulated outcomes, pending account and blocked credit account, delivery confirmation and onward navigation, guest and signed-in address stages. No live browser or DB tests performed here.
