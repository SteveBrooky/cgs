# Stage 4.4A — Branded quotation preview (0.4.4.1)
Requires accepted 0.4.3, migration 020. Back up TEST application and database before overlaying this patch. Run bin/migrate.php for migration 021. Do not rerun a failed structural migration blindly.

System administrator: Settings > Company & quotation settings. Enter verified legal/trading names, GST number, NZBN, address, contact details and approved terms. No invented registration details or legal terms are seeded. Settings are environment-local database data.

Sales > open draft quotation > Quotation document. Save presentation options, then Preview / print quotation. Preview opens a standalone, authenticated draft document. Print / Save as PDF uses browser print (A4), not a server PDF library. The draft label is always visible in print. The saved header/customer snapshot and current saved line values drive totals. The document is live and not an immutable issued revision. Issuing and acceptance workflow are reserved for subsequent stages.

Customer document includes descriptions, references, quantities, headings/comments, customer notes, payment terms, company details and totals. Internal costs, credit limits, margins, internal notes, catalogue snapshots and requirements/instructions are excluded. Use customer notes or explicit comment lines for requirements intended for the customer. Package mode hides unit/line prices and line discount amounts, but retains overall package discount and net/GST/total. Acceptance specimen is optional and does not record acceptance.

Run php bin/test_quotation_document.php (35 assertions) and php bin/test_quotation_lines.php (58 assertions). Verify in browser: save company settings, both price modes, signature specimen, multiline notes, multi-page print/PDF, totals against builder, permission checks, draft-only preview and settings persistence. MySQL and browser integration are not tested in the build environment.

After TEST acceptance, extend the existing sync script manifest with:
app/quotation_document.php
assets/quotation_document.css
assets/quotation_document.js
bin/test_quotation_document.php
database/migrations/021_quotation_documents.sql
STAGE4_4A_README.md
Then preview/apply using the existing utility. DEV company settings must be entered separately. Verify migration 021 and release 0.4.4.1. Inspect git status and commit reviewed source only.
