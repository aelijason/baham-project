# Remaining prototype consumers

The normal member search routes in `routes/web.php` use controllers whose names include `Synthetic`; they serve real accounts under `identity.account`, so their names are not evidence that the functionality is disposable. Normal identity capture uses `resources/js/verification/identity-capture.js`, `capture-engine.js`, `IdentityVerificationController` and `ImagePreparer`; it does not use the removed guided-session API.

| Remaining resource | Current consumers and treatment |
| --- | --- |
| `identity.preview` middleware / `EnsureIdentityPreview` | Still used by explicit preview route groups. Normal account middleware and member-settings authorization no longer fall back to it. Retained until those preview routes and their consumers are removed. |
| Synthetic discovery, consent, safety and conversation routes/controllers | Preview member dashboard, preview views and `tests/browser/guided-capture-smoke.mjs`; separate from normal Search Profiles. Retained pending coordinated removal of those consumers and any existing preview records. |
| Synthetic verification and image-prototype routes/controllers | Preview dashboards, admin queues and dedicated access/storage/security tests. Normal verification uses its own policy and controller. Retained pending coordinated removal of preview consumers; do not remove shared image-preparation code. |
| Synthetic payments, boosts, regional pricing and bank routes | Preview member/admin pages and synthetic payment tests. These are distinct from real payments and membership. Retained pending their own coordinated cleanup; they do not grant real entitlements. |
| Synthetic assisted matchmaking, proposal, commission, withdrawal, finance and admin overview routes | Preview dashboards and their tests. Retained pending coordinated cleanup; they do not implement real Recommended Matches. |
| `config/identity.php` preview settings and image prototype settings | Consumed by the retained preview middleware, policies and controllers. Retained until those consumers are removed. |
| Synthetic demo classes used as isolated test fixtures | Referenced by automated tests; no manual search-demo command remains. Retained as internal fixtures. |
| Historical synthetic/prototype tables and migrations | Existing account deletion cleanup references them; retain historical migrations and records. |

Removed in this task: the `baham:local-test-admin` command, which created a fictional administrator in local SQLite. Its tests now verify that the command is not registered in testing, local or production. The old guided-session API and its application assets were removed previously; its browser fixture now points to the normal identity page and is syntax-checked, not browser-accepted.

Latest account cleanup: `AccountAvailability` governs normal account release independently of preview mode. Real environments retain the configured account switch and SMTP requirement; automated tests may use the isolated array transport. Preview groups, their dashboard links and test consumers remain and have not been removed in this batch.
