# CGS 0.5.13-D2.1
Requires installed D2 (migration 051). No new migration.
Back up changed files. Extract ZIP into its own directory. From that directory run, for TEST:
rsync -av app/ /Applications/MAMP/htdocs/cgs_test/app/ && rsync -av bin/ /Applications/MAMP/htdocs/cgs_test/bin/ && rsync -av index.php RELEASE_0.5.13_D2.1_README.md /Applications/MAMP/htdocs/cgs_test/
After acceptance, repeat with /Applications/MAMP/htdocs/cgs/ (Dev must already be at D2).
Run bin/test_cgs_0513d2.php using MAMP PHP 8.3.28 from each application root. Expected: 25 checks passed.
Pending account requests now visibly block when current credit eligibility fails. They remain cancellable and can be retried using an eligible method. Account request creation also checks fresh eligibility under a database lock. No automatic order creation or real payment. Card simulation remains available for customers on credit hold when harness enabled. D3 must revalidate credit when actually consuming a request. Live database and concurrency testing not performed here.
