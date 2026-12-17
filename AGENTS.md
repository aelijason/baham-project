# Baham — repository instructions
Read docs/MASTER.md, docs/DATABASE.md, docs/SECURITY.md and docs/PROGRESS.md before every task. Execute only the requested task. Laravel only; no Next.js. Inspect existing code and git status before editing. Preserve unrelated changes and real member data. Never invent business rules, credentials, provider APIs or production approvals. Ask the owner when a consequential decision is unresolved. Develop normal application workflows for actual accounts; isolated synthetic fixtures remain appropriate for automated tests. Never commit secrets, identity documents or private photographs. Add appropriate migrations, policies, validation and tests with each feature. Do not disable security to pass tests. Run relevant tests and report actual commands and results. Do not deploy, push or perform destructive migrations without approval. Update PROGRESS.md after each task; distinguish implemented, tested, blocked and deferred. Investigate failures and continue independent safe work; do not claim acceptance when criteria fail.

Also read BUSINESS_MODELS.md, UI_UX.md and HOSTING_AND_LAUNCH.md in docs. MASTER.md and the detailed registers are complementary; report conflicts rather than resolving silently. Future backlog is not authorized for implementation.

Read docs/OWNER_DEVELOPMENT_POLICY.md for the owner's current development and cleanup directive. Historical synthetic-only development requirements are superseded where they conflict with it; existing code gates remain in force until safely refactored and verified.

## Permanent development instructions

- Use `scripts/php.cmd` for Artisan, PHPUnit, Pint and all other PHP commands. Verify its PHP version before running PHP-dependent commands; do not use the system PHP 8.2 executable.
- Normal account authorization must remain independent of preview authorization.
- Retained prototype-only routes must remain inaccessible to ordinary accounts and must not be presented as completed production functionality.
- Review and remove obsolete prototype resources when developing their corresponding modules, preserving legitimate functionality and data.
- Search Profiles is implemented, pending owner browser acceptance.
- Preserve all unresolved technical issues in `docs/PROGRESS.md`.

All future modules must use the shared global button design system in docs/BUTTON_DESIGN_SYSTEM.md and the reusable x-button component where appropriate. Preserve semantic variants for navigation, icon-only, loading, disabled and destructive actions; do not add page-specific button systems.

## CSS development standards

- Reuse existing global components and design tokens; avoid duplicate CSS and unnecessary inline styles.
- Check Blade, PHP-rendered views, JavaScript/Alpine dynamic states and responsive/RTL selectors before removing styles. Preserve uncertain selectors.
- Remove obsolete styles when replacing a component only after confirming equivalent shared styling and interaction behavior.
- Preserve keyboard focus, reduced motion, responsive layouts, Urdu RTL and specialized controls.
- Keep CSS organization and intentional exceptions documented in `docs/CSS_ARCHITECTURE.md`; use the PHP 8.4 wrapper for PHP verification as required above.