# Release 0.5.13-D3C.5.1a
Requires D3C.5.1. No database migration or configuration changes.
- Product filter controls share a bottom edge and field height.
- Staff and prepared draft action rows align; discard uses native confirmation instead of a checkbox. Buttons remain disabled until JS initialises; server still requires confirmation flag, CSRF, ownership and revision.
- Prepared view: Edit, Discard draft, Return to sales in progress (right aligned on desktop).
- Updated prior rendering assertion and eight additional PHP mock-PDO tests. Total 557 checks across 14 scripts passed. Five Chromium fixture checks passed; no live MySQL or Safari test performed.
- Install TEST first, verify baseline and release checksums, functionally accept, then promote identical patch to Dev. If Dev still at D3C.4, apply D3C.5.1 first.
