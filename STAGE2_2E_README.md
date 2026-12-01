# CGS Stage 2.2E — official branding
Prerequisite: accepted Stage 2.2D.2 (migrations through 011). No new migration.

Patch replaces index.php with the Stage 2.2D.2 entry point plus presentation changes; adds assets/brand.css and web-sized derivatives of the supplied official CGS artwork. No business modules, settings, database records, or existing photographs are replaced. Original artwork remains in the supplied Archive(6).zip. The previous coherent.png is intentionally retained for compatibility.

Install in TEST first, after backing up the current index.php/application. Use the same package in DEV after acceptance. Keep each environment's config/local.php intact. Environment label is derived from environment setting, not a database identity check; ensure the TEST connection actually points at cgs_test. DEV is yellow, TEST red, production neutral, unknown configuration explicitly labelled. Refresh browser if favicon is cached.

Checks: sign-in logo on light background; official white-text header logo; correct environment indicator; dashboard and navigation; Products and Price review routes; mobile layout; sign-out. No changes to selling prices or data are expected.

Validation: PHP lint; offline Chromium layout checks at desktop and mobile using mocked authentication and module list (not live MySQL); source comparison confirms request handling and business routes unchanged. Live MAMP acceptance required.
