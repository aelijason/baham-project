# Administrator global search

The admin header posts the query to the authenticated global search endpoint. The existing workspace policy and each provider's `allowed` method must pass before a provider is queried. Preview results are capped at five per category and 20 overall; full category results use bounded pages. Search input is not written to application audit events. The existing destination routes continue to enforce their own authorization.

## Provider contract

Implement `App\Modules\Identity\Search\AdminSearchProvider`: provide a stable key and label, authorize the administrator in `allowed`, and return at most `limit + 1` lightweight authorized result arrays from `search(term, limit, offset)`. Each result has `title`, `detail`, `url` and `icon`; never return confidential notes, raw private files or unapproved sensitive fields. Add the provider to `AdminGlobalSearch::providers` only after its module, destination authorization, rate limits and tests are ready. The extra result indicates a next page. Use bound parameters, escape literal LIKE wildcards and support SQLite and MySQL. Do not use sample records in the live application.

Current providers cover admin pages, members, identity reviews, photo reviews and member reports. Member searches use existing authorized display names and email, plus numeric member ID; encrypted phone numbers are not searched. Identity records are exposed only under the existing identity-review policy. Photo records are restricted to the existing local/testing review gate and can be found by exact UUID or numeric member ID. Reports use their numeric reference or stored reason. Only supported routes appear in page shortcuts.

Interest/contact exchanges, matchmaking, agents, memberships, payments, refunds, administrator management and richer audit search require actual authorized workflows, safe searchable fields and independently authorized destination pages. Do not expose synthetic preview records or imply these modules are operational. No external search service or new database table is used.

The admin workspace currently renders English by owner decision. The search layout uses logical spacing but Urdu translations and RTL browser acceptance are not complete. Access logs at the web server or proxy must also be configured appropriately; the application does not record query text in its audit events. The legacy member-only autocomplete endpoint remains for compatibility.

## Verification and acceptance

`tests/browser/admin-global-search-smoke.mjs` starts an isolated Laravel server via `scripts/php.cmd`, creates synthetic fixtures in a separate SQLite database and signs in as a synthetic administrator. It loads the built assets independently of an existing development-server hot file. It checks shortcut and result searches, direct destinations, category pagination, focus and keyboard handling, error/retry, stale requests, clear and outside dismissal, and viewport bounds at 320, 768 and 1440 pixels. The scroll stress case uses a synthetic mocked response. This does not replace owner acceptance with real administrator permissions, other browsers, screen readers or production storage.

Per-category View All actions open authorized paginated record results; admin page shortcuts have no separate results page. The UI does not present a combined total or counts for unreturned records. Admin Urdu/RTL support remains deferred by the current owner language policy. The registration stylesheet still references `/images/homepage/hero.webp` from the public directory; Vite reports that it leaves this URL for runtime. The tracked image exists locally, but its availability on any deployment has not been verified.

## Phase handoff (2026-12-19)

The approved search scope is implemented; owner acceptance with actual roles,
additional browsers and assistive technology, production deployment checks and
MySQL performance validation remain pending. See `docs/ADMIN_FOUNDATION_HANDOFF.md`.
