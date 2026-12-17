# Day 01 Task 3 — Foundation architecture

**Owner decision, 12 December 2026:** The current development policy is in [OWNER_DEVELOPMENT_POLICY.md](OWNER_DEVELOPMENT_POLICY.md). Historical synthetic-only manual development requirements are superseded; existing code restrictions remain until safely changed and verified. Security, consent, preservation of real data, and production release safeguards remain required.

Current account implementation: see the Day 02 Task 2 section below. Earlier sections document staged foundations and do not imply real registration or launch approval.

Day 02 Task 3 hardens the existing exact-role middleware to reject malformed role declarations. The registered `provision-privileged-account` gate uses PrivilegedAccountPolicy and denies every actor until a provisioning workflow is approved. There is no new provisioning route/command, account, role or schema. Existing WorkspacePolicy, member-only registration validation, mass-assignment allowlist and constrained role migration remain in force. Role-boundary tests now use actual login/session reloads, unverified actors, role revocation, seed checks and write-route inventory. Admin MFA and audited live provisioning remain unimplemented release gates.

## Implemented boundaries

Laravel modular monolith, Blade views, Vite/Tailwind assets and the existing Laravel sessions/cache/queue infrastructure. See [module boundaries](../app/Modules/README.md). No additional frontend framework, role package, provider API or external asset was introduced. Livewire/Alpine remain available choices for later interactive features and are not installed by this task.

The shared authentication principal remains `App\Models\User`. Feature code lives under `App\Modules` using the existing Composer namespace mapping. Application timestamps remain UTC; Asia/Karachi is the intended display zone for future dated UI.

## Role skeleton

`Role` has exactly member, agent and admin. The additive users migration defaults existing and future rows to member and constrains allowed database values. Role is intentionally excluded from User's mass-assignment allowlist; no role-changing HTTP endpoint, admin account, agent account or default privileged password is created. Future registration must always select member server-side; privileged provisioning requires its own restricted, audited workflow.

The `access-workspace` gate delegates to Identity's WorkspacePolicy. The role middleware validates its configured role with `Role::tryFrom` and authorizes it before rendering. No administrator bypass exists. Guests and other roles receive 403. Authentication forms and redirects are deferred, so guests are not redirected to a nonexistent login route.

| Route | Name | Access / content |
| --- | --- | --- |
| `/` | home | Public holding page |
| `/member` | member.home | Member role only; empty workspace |
| `/agent` | agent.home | Agent role only; empty workspace |
| `/admin` | admin.home | Admin role only; empty workspace |
| `/up` | framework health | Existing health endpoint |

Navigation offers Home and only the authenticated principal's authorized workspace. Role checks grant access solely to empty shells; they do not imply verification, active account status, entitlements, agent approval, admin MFA or permission to view another person's records. Those object-level controls must accompany their later features. There are currently no cross-account object endpoints to authorize.

## Base layout and template integration

The shared Blade layout provides a responsive header/footer, main landmark, keyboard skip link, visible focus, escaped status/error messages, document title and asset loading. Home, role workspaces and 403 responses use it. Only implemented routes appear in navigation; registration is explicitly unavailable. No fabricated people, activity, testimonials, prices, photos or provider claims appear.

On 2026-12-02 the owner selected custom Laravel Blade design instead of a purchased template. Third-party template integration is no longer required. Final logo, palette and typography approval remain pending. The current neutral system-font layout is provisional; it does not select the final emerald/gold tokens. Existing logo/reference files remain untouched and excluded from Git. No assets were copied from the third-party reference screenshot.

For custom design: build original shared Blade components and local Vite assets, retain Laravel routes, CSRF, escaping, validation and policies, and check 360/768/1440 widths, keyboard/focus, contrast and states. Do not copy the third-party reference artwork. Any use of existing logo assets still requires approval. This plan grants no authority for later numbered tasks or deployment.

## Verification scope

Role tests cover the complete three-by-three access matrix, guest denial, role defaults, mass-assignment and query-string escalation attempts, invalid database role rejection, unknown middleware roles and status escaping. Existing foundation/queue tests remain in place. Local headless Chrome checks at exact 360/768/1440px viewports verified no horizontal overflow and visible skip-link focus after Tab; captured screenshots were visually reviewed. A disposable in-memory migration check verified fresh install, role rollback and forward migration of an existing synthetic account to member. Production MySQL behavior, full keyboard/screen-reader flows and physical-device behavior remain unverified.

Day 01 architecture was accepted by the owner on 2026-12-02, followed by authorization for Day 02 Task 1. Custom Blade design direction is selected; final brand decisions remain pending. The historical foundation description above records Task 3 scope.

## Day 02 Task 1 public presentation

The holding page has been replaced with an original public-site design proposal and 12 additional explicit GET pages. Public content is static Blade: no new models, database migrations, object policies, controllers or input-persistence endpoints are required. Shared components provide page headings, a service-preview notice, FAQ disclosures and a decorative SVG motif. An accessible disclosure button enhances the mobile navigation; navigation remains visible without JavaScript. Native details/summary keeps FAQs keyboard-operable without a frontend library.

Routes and headings are enumerated in `tests/Feature/PublicPagesTest.php`. Task 1 introduced login/registration availability notices; the subsequent Task 2 implementation replaces those with guarded synthetic account forms and validated authentication actions, described below. Contact and agent pages accept no personal data. No wildcard route can select arbitrary templates. Existing role workspaces still use the exact-role middleware/policy.

Commercial, contact and legal gaps are shown honestly: prices absent, no checkout, contact channels unconfirmed, and privacy/terms expressly not final. The custom palette and local serif/system typography remain design proposals awaiting visual acceptance. This public preview is not launch-ready service approval.

## Day 02 Task 2 — synthetic account access

Identity now owns registration/session/verification/password/locale controllers, RegisterRequest, password rules, preview and locale middleware, and its explicit service provider. Framework session authentication, signed EmailVerificationRequest and the password broker are used; no authentication package or external provider was installed. The existing role policy remains authoritative for empty workspaces, now also requiring verified email. Email verification is not identity-document approval.

Only local/testing environments with `identity.preview_enabled=true` and mailer log/array can open account endpoints. The example environment defaults this flag off; the existing ignored local environment and PHPUnit enable it. Production and SMTP configurations are rejected regardless of the flag. Logout is still available to authenticated sessions when preview access closes. Real registration requires future release/legal/mail work; this flag is not a production registration approval mechanism.

Registration normalizes email, permits only example.test synthetic addresses, validates the 18th birthday using Asia/Karachi date, requires adult declaration and local-preview acknowledgement, and forces member/unverified server-side. Acknowledgement is not acceptance of final legal terms. Passwords require 12+ characters and at most 72 UTF-8 bytes to avoid bcrypt truncation. Birth date is encrypted at rest, hidden from serialization, and not flashed on validation failures. Account fields and future profile storage reconciliation are documented in DATABASE.md.

Login and registration rotate sessions. Logout invalidates the session and rotates its CSRF token. AuthenticateSession detects password-hash changes so older sessions are rejected after resets; remember tokens rotate during reset. Recovery always gives the same public response for existing/missing accounts, uses hashed expiring single-use broker tokens, and does not log a user in automatically. Successful actions redirect to known internal routes; verification uses signed, expiring links bound to the authenticated ID and email hash. Resend/registration/login/recovery are rate-limited. CSRF protection remains active.

English/Urdu account copy, validation and mail are supplied. A POST/CSRF-protected locale switch accepts only en/ur and whitelisted return routes; reset context is carried only through validated local route parameters. Notifications use the user's saved locale. The mail HTML layout adapts the framework's MIT-licensed layout to set RTL and text alignment. Header navigation is translated; remaining English public/footer content has explicit language/direction metadata. Complete public translations and linguistic review remain launch requirements.

Account routes are explicitly declared in routes/identity.php and listed by `artisan route:list`. No live mail provider, identity collection, staff delegation, final legal text, account status model, admin MFA or Task 3 provisioning workflow is introduced here. No new public object endpoint exists beyond Laravel's self-authorized email verification; existing role policy and framework guards/verification authorization are reused.
