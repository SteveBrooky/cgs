CGS 0.5.13-D3B.2B.3d.1 — Procurement draft feedback
Requires 3d and migration 055 already applied. No new migration.
Back up app/procurement.php, app/purchase_order.php and index.php before copying.
Shows explicit reason and link to Manual order review when unresolved demand blocks the button. Explains Include selection. Failed aggregate draft submissions return to Purchase requirements with the server validation message rather than a purchase order page (possibly referencing a rolled-back insert). Existing stock, draft overlap, permissions and purchasing authority controls are unchanged. No automatic selections or relaxation of incomplete-demand checks.
Browser and database tests required: select SKU and create draft; submit with no selection; check overlap warning; check blocked incomplete demand and manual review link; check successful redirect to draft.
