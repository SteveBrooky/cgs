# Stage 4.5.5.3.1 — presentation and incoming stock visibility
Release 0.4.5.15; requires 0.4.5.14 with migration 032. No new migration.

- Shared display date helper: dd/mm/yyyy, existing timestamp times retained; supplier PDFs use dd Mon yyyy. ISO input values and storage unchanged. Archived PDFs unchanged. Native date controls depend on browser locale.
- Compact freight status dropdown and vertically centred purchase order and stock register cells.
- Stock register shows issued On order quantities, drill-down via SKU to associated purchase orders and expected dates. Operations/system admin can open linked purchase orders; other inventory roles see reference and arrival only.
- Issued quantities are not physical or reservable stock. Receipts and replenishment/approval controls are separate future stages.
- Upload all files together. Add app/display_date.php and this README to local sync manifest; existing paths must already be included.
- No browser, live MySQL or native PDF test performed here.
