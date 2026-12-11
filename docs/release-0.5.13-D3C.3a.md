# CGS 0.5.13-D3C.3a
Requires accepted D3C.3. No SQL migrations or environment configuration changes. TEST first, then Dev. If Dev is still on D3C.2a, promote D3C.3 before this patch. Baseline hashes include unchanged dependencies; final hashes cover the combined D3C.3/D3C.3a files. Back up before applying. D3C.3-release.sha256 describes the older release and is historical after this patch.

- Direct Cash Sale billing is optional; explicit billing entry must be complete; delivery remains mandatory for delivery. Registered customer and quotation conversion validation is unchanged. Named purchaser and contact details remain required. Direct Cash Sale amendments support omitted billing.
- Customer selection uses transparent result buttons with hover/focus styling.
- Sales order register defaults to not fully completed, including cancellations; separate recorded/confirmed/partial/dispatched/cancelled/completed/all filters. Operational completion requires confirmed status, full dispatch and latest completion/reopen event being complete. Reopened orders reappear. Invoice and payment status remain independent. Search and pagination preserve filter; existing Back to source preserves filter, search and page. 50 rows/page in descending order.
- Version and stylesheet cache key updated.

Acceptance: verify no-billing collection and delivery, manual billing, missing delivery rejection, customer result styling and selection, all status filters including reopened and completed, search and pagination, Back to source, and amended direct Cash Sale. Run the regression suite before promoting. No live MySQL test performed in build environment.
