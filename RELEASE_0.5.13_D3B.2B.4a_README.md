# 0.5.13-D3B.2B.4a — Purchase completion presentation
Baseline: accepted 0.5.13-D3B.2B.4. Presentation only, no migration.
- Separate item descriptions and right-aligned extended amounts (ex GST).
- Single full-width border above grand total; common right edge for all amounts.
- Shop stylesheet cache version updated. Applies to simulated card and account completion.
Install after backup into TEST first: copy app/, assets/, shop/, index.php and this README over the corresponding existing paths, then repeat in Dev after acceptance. No configuration changes.
Regression checks: D3A 25, D3B.2A 15, D3B.2B.2 17, D3B.2B.4 24; PHP lint passed. Browser fixture checks cover both completion modes and narrow widths; live MAMP/Safari acceptance remains outstanding.
