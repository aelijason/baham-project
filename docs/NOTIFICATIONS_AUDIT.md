# Notifications functional audit — 2026-12-20

Scope: current Laravel Notifications implementation on `feature/notifications`. Automated tests use isolated SQLite fixtures. Browser checks used a separate temporary SQLite database and a headless Edge session; they did not touch the owner's account. The 58 checks are 33 PASS, 18 PARTIAL, 5 DEFERRED and 2 NOT TESTED. `PASS` means the behavior was executed. `PARTIAL` means only some behavior was exercised or a requested part is absent. `NOT TESTED` is not acceptance.

Evidence abbreviations: **F** = Laravel feature tests, **B** = browser checks conducted before the owner-requested removal of the browser script, **S** = source/schema inspection, **L** = local Docker migration and integrity checks recorded in PROGRESS.md. The Notifications feature test file was also removed at the owner's request; historical results remain recorded below.

The isolated browser screenshots were visually inspected during the audit and subsequently removed at the owner's request. The historical browser run exercised a second process creating a new notice and the open page refreshing its counts. Historical full-suite figures are recorded in PROGRESS.md.

| Feature | Status | Test method and evidence | Issues / fixes |
| --- | --- | --- | --- |
| Member inbox loads and is owner scoped | PASS | F, B | Local Docker missing-table 500 was fixed by the backed-up additive migration in the previous task. |
| Anonymous, unverified and nonmember access | PASS | F | Guest denied; unverified redirected; agent denied. |
| All, unread, interaction, account and archived tabs | PASS | F, B | Empty archive also checked in Edge. |
| Membership tab | PARTIAL | F, S | Tab works as an empty filter; no live membership/payment event source. |
| Active, unread and archived counts | PASS | F, B | Stale-actor regression corrected ghost counts before pagination. |
| Action-required and completed counts/filters | PASS | F, S | Resubmission transition and completed-state label corrected. |
| Category counts | PASS | F | Interaction, membership and account tab counts now come from the same authorized active query. |
| Translated title, description, icon, priority and read marker | PASS | F, B | Fixed templates avoid private payloads. |
| Relative/exact timestamps and date grouping | PARTIAL | B, S | Rendered and grouped; timezone/translation quality was not independently verified for every locale/date boundary. |
| English title and description search | PASS | F, B | Both title and body searches exercised. |
| Urdu search | PASS | F | Urdu template search exercised in HTTP test. |
| Category, read/unread, action and date filters | PASS | F | Combined filters, custom range, read/unread and action-state transition exercised. |
| Newest/oldest sorting | PASS | F | Oldest first checked against a deliberately older fixture. |
| Reset filters | PARTIAL | S | Link is present; browser click was not exercised. |
| Filtered count, page size, pagination and retained query | PASS | F, B | 12-record browser fixture checked page 2 with search retained. |
| Individual read/unread and persistence | PASS | F, B | Detail marks read; browser action marked unread after redirect. |
| Individual archive/restore | PASS | F | Owner-scoped mutations and archived view exercised. |
| Notification detail and unavailable source | PASS | F, B | Removed identity source renders safe unavailable state. |
| Context actions and current authorization | PARTIAL | F, S | Safe named routes and source checks reviewed; each destination was not clicked in a browser. |
| Expired/completed action wording | PARTIAL | F, S | Resubmission/completed state fixed; every request lifecycle was not browser checked. |
| Success/error feedback | PARTIAL | F, S | Bulk redirect and validation covered; all toast/error permutations were not visually exercised. |
| Bulk checkbox, select page and selected count | PASS | B | Browser exercised one selection and page selection. |
| Disabled bulk Apply with no selection | PASS | B | Fixed during audit; Edge confirmed disabled initial state. |
| Bulk read/unread and mark all read | PASS | F | State and scoped counts verified. |
| Bulk archive/restore across tabs | PASS | F, B | Edge archived and restored 12 isolated records. |
| Bulk scope across filters and pages | PARTIAL | F, B | Page-level selection and owner checks passed; selection across multiple pages was not offered or tested. |
| Bulk confirmation and partial-result feedback | PARTIAL | S | No confirmation step; server rejects invalid/foreign IDs rather than a partial update. |
| Permanent dismissal/deletion | DEFERRED | S | Disabled per owner decision; no delete/cleanup route. |
| Header bell, badge and zero-hidden state | PARTIAL | F, B, S | Initial workspace-search badge mismatch fixed; header and nav now share the count. Zero-hidden presentation was inspected in source only. |
| Dropdown recent items, View All and mark all | PARTIAL | F, B, S | Opening/Escape checked; every link and mark-all form were not clicked in browser. |
| Outside-click close and keyboard focus | PARTIAL | S | Shared disclosure handler reviewed; outside-click/focus return not exercised in browser. |
| Opening dropdown leaves read state unchanged | PASS | B | Edge kept 12 unread on open. |
| Sidebar/header/page count synchronization | PASS | F, B | An independent process added a notice; an open page, header and sidebar refreshed counts from 12 to 13 and offered list reload. |
| Supported in-app preferences | PASS | F | Existing settings tests and notifier enforcement; unsupported external toggles hidden. |
| Save, refresh and later-login preference persistence | PARTIAL | F | Save/reload tested; separate later-login browser session not exercised. |
| Essential account alerts and promotional consent | PARTIAL | F, S | Essential alerts cannot be switched off; promotional channel/event has no live publisher. |
| Reset defaults, quiet hours, frequency and sounds | DEFERRED | S | Not implemented or approved. |
| External email, SMS, WhatsApp and push channels | DEFERRED | S | No supported delivery integration in this module. |
| 30-second protected polling and refresh errors | PARTIAL | S, F, B | Cross-process refresh and feed/error contract tested; a full timed 30-second cycle and offline recovery were not browser simulated. |
| Duplicate prevention and transaction rollback | PASS | F | Recipient/dedupe uniqueness and rollback covered. |
| Interest request/acceptance integration | PASS | F | Existing workflow tests plus stale-index count regression. |
| Private photo request/decision integration | PASS | F | Existing workflow tests cover owner/recipient. |
| Local identity and profile-photo review integrations | PASS | F | Existing review tests assert notification records. |
| Password/security integration | PASS | F | Existing password workflow tests assert notification. |
| Recommendations, messaging, visitors and contact exchange | DEFERRED | S | No approved live producer or entitlement/consent path. |
| Membership, payments, personal matchmaking, support and announcements | DEFERRED | S | Real source workflows, delivery rules or publisher are missing. |
| Schema, indexes, ownership, read/archive timestamps | PASS | F, L, S | Additive table migrated locally; source and backup integrity verified. |
| MySQL concurrency, queue retries and large-inbox performance | NOT TESTED | S | No MySQL concurrency or load run; in-app writes are synchronous. Exact actor validation adds per-actor work to inbox queries. |
| Privacy: blocks, revoked source, cross-account mutation and safe links | PASS | F | Forged detail/update/bulk IDs denied; stale/revoked source suppressed. |
| XSS/open redirect and preview separation | PARTIAL | S, F | Fixed templates and named routes reviewed; hostile browser payload and all preview boundaries not independently exercised. |
| CSRF and rate limiting | PARTIAL | S | Middleware and forms inspected; explicit negative CSRF/rate stress tests not run in this audit. |
| Existing Baham design and responsive widths | PASS | B | Edge checked 1920, 1440, 1024, 768, 430, 390 and 360px without horizontal overflow; 390px screenshot inspected. |
| Urdu RTL mobile layout | PASS | B | 390 and 360px checked without horizontal overflow; 360px screenshot inspected. |
| English/Urdu key parity and state after language switch | PASS | F, B | Translation key parity and browser locale transition checked; notification count remained 12. |
| Browser console errors and failed network requests | PARTIAL | B | No captured runtime exceptions or console errors; network failures were not independently collected. |
| Empty, no unread, no results, loading and offline states | PARTIAL | F, B, S | Empty archive checked; all other visual states were not exercised. |
| Inbox database error and retry state | PASS | F | New 503 retry view and safe JSON feed response tested without SQL exposure. |
| Owner's existing-account browser acceptance | NOT TESTED | L | Isolated browser fixture passed; owner's authenticated session was not accessed. |

## Audit findings

1. A search-index row could remain after an actor became ineligible. The page filtered out the notice after pagination, while counts and badges still included it. `NotificationQuery` now applies current actor eligibility before counting and paging; a stale-index regression test passes. This adds per-actor eligibility checks and needs a measured load test before a large-scale release.
2. Bulk Apply stayed enabled with no selected notice. The button now disables when nothing is selected, and the Edge test checks selection state.
3. The workspace search navigation initially showed a zero badge while the header showed the real count. Header data is computed before all navigation copies render; the browser fixture confirmed matching initial counts.
4. Completed identity resubmission notices were absent from the completed filter, and some completed event details said no action was required. Query and detail state now agree; a status-transition test passes.
5. A notification database query failure produced the generic 500 page. The inbox now renders a 503 retry state and the feed returns a safe 503 JSON message; an injected database-failure test passes.
6. Category tabs filtered records but omitted counts. Interaction, membership and account tab counts now use the authorized active query; a feature assertion checks the values.
7. Adding category counts made the last tab partly clipped at 1440px. The notification tabs now wrap at wide dashboard widths while retaining horizontal scrolling on narrow screens; the final 1440px screenshot shows every tab.
8. An already-open inbox kept stale statistics while the header polling badge changed. The feed now returns authorized counts; the page updates its statistic and tab values and offers a list reload when results change. The isolated Edge test added a notice from a separate PHP process and observed synchronized counts without a full page reload.

## Remaining limits

The isolated Edge run covered a substantial path but did not exercise every requested journey, especially live multi-session polling, offline recovery, every deep link, preference changes through the browser, and the owner's existing account. The screenshots establish inspected 390px English and 360px Urdu layouts only. No production deploy, external delivery, MySQL concurrency test, or member data fixture was created. Permanent deletion stays disabled by owner decision. The feature remains unaccepted.
