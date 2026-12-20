# My Membership browser audit — 2026-12-20

Scope: the owner-approved read-only normal-member page. The audit used Edge against an isolated temporary SQLite application, a verified normal member account, and no real member or financial data. Browser script: ignored `.tools/membership-qa.mjs`. Screenshots: `.tools/membership-qa-304c4821-e3fe-4926-89ed-882490fc4110/`. `PASS` means exercised in the browser; `FIXED` means a browser defect was reproduced and retested. Tests of unavailable commercial workflows are marked `DEFERRED` rather than claimed as passed.

| Feature | Browser Test | Initial Result | Issue Found | Fix Applied | Retest Result | Evidence |
| --- | --- | --- | --- | --- | --- | --- |
| Login and page-wide rendering | Opened login then signed in | FIXED | New `membership.php` translation group collided with a shared layout label on Windows, causing HTTP 500 | Renamed group to `member_membership.php` in both locales | Login and member pages rendered | Edge run; feature test |
| Sidebar navigation and active state | Clicked My Membership from dashboard | PASS | None | — | Correct route and active item | Edge run |
| Old placeholder URL | No authenticated browser click in this audit | NOT TESTED | Prior 404 repaired in preceding task | Existing redirect retained | Feature test passed | `MemberMembershipTest` |
| Five internal tabs | Clicked each tab in English and Urdu | PASS | None | — | Active tab and content changed | Edge run |
| Repeated navigation and refresh | Clicked tabs repeatedly; direct navigation tested, browser reload not explicitly tested | PARTIAL | None | — | Direct navigation passed | Edge run |
| Current Free status | Checked summary, badge and absence of paid expiry | PASS | None | — | Correct Free state | Edge run; screenshot |
| Four plan cards | Opened Plan Options | PASS | None | — | Four cards; only Free marked current | Edge run; screenshot |
| Mobile plan expansion | Clicked first card summary closed and open at 390px | FIXED | Cards were non-collapsible and excessively long on mobile | Converted plan cards to accessible native `details` | Both transitions worked | Edge run; mobile screenshot |
| Premium duration wording | Inspected plan page | FIXED | English showed “1 months” | Added singular label | “1 month” displayed | Edge screenshot |
| Plan comparison | Opened Compare Plans at multiple widths | PASS | None | — | Matrix rendered and table stayed inside page | Edge run; screenshot |
| Current benefits | Opened My Benefits | PASS | None | — | Free benefits shown | Edge run; screenshot |
| Empty history | Opened Membership History | PASS | None | — | No fabricated paid records | Edge run; screenshot |
| Urdu switch from Membership | Submitted Urdu language form | FIXED | Form returned to home because new route was absent from locale allowlists | Added `member.membership` to form and controller allowlists | Remained on Membership in RTL | Edge run; feature test |
| English responsive grid | Tested 1920, 1440, 1366, 1280, 1024, 820, 768, 430, 414, 390, 375, 360, 320px | PASS | No page overflow or wrong grid count detected | — | Four, two and one columns at declared breakpoints | Edge run; screenshots |
| Urdu RTL overflow | Switched via UI and clicked every tab at 360px | PASS | None | — | No page overflow | Edge run; screenshot |
| No payment control | Inspected rendered UI and browser requests | PASS | None | — | No checkout or payment submission | Edge run |
| Browser console and network | Recorded JS exceptions, console errors and local HTTP failures in final run | PASS | Initial 500 identified above | Translation fix | No recorded errors in final run | Edge run |
| Free privacy boundary | No private photo/contact unlock was exercised | PARTIAL | — | — | Page offers no bypass controls; cross-module privacy not browser tested | Source and feature tests |
| Paid statuses and expiry | No approved normal paid subscription source | DEFERRED | — | — | Not available | Owner read-only decision |
| Billing duration selector and checkout | No approved payment workflow | DEFERRED | — | — | No operational selector or checkout | Owner read-only decision |
| Upgrade, downgrade and renewal | No approved lifecycle/payment rules | DEFERRED | — | — | No operational actions | Owner read-only decision |
| Paid entitlements and usage limits | No approved paid enforcement or usage policy | DEFERRED | — | — | No paid access granted | Owner read-only decision |
| Paid history and receipts | No normal paid records or receipt source | DEFERRED | — | — | Empty history is truthful | Owner read-only decision |
| Membership notifications | No genuine paid events | DEFERRED | — | — | None generated | Owner read-only decision |
| Promo codes and payment methods | No approved checkout integration | DEFERRED | — | — | None shown | Owner read-only decision |
| Active, pending, failed, suspended states | No normal lifecycle records or payment verification | DEFERRED | — | — | No demo states shown | Owner read-only decision |
| Two independent browser accounts | Not exercised | NOT TESTED | — | — | No browser claim | Scope limit |
| Owner's existing account on port 18000 | Not authenticated in this audit | NOT TESTED | — | — | Owner acceptance pending | Scope limit |
| Network outage and retry | Not exercised | NOT TESTED | — | — | Pending | Scope limit |

Totals: **29 checks: 11 PASS, 4 FIXED, 2 PARTIAL, 8 DEFERRED, 4 NOT TESTED**. Four confirmed issues were fixed: two functional, one responsive, one copy issue. The page is ready for owner review of the supported read-only scope; this audit does not approve paid membership or production release.

Automated verification: `scripts/php.cmd artisan test --compact tests/Feature/RoleBoundariesTest.php tests/Feature/MemberMembershipTest.php` passed 14 tests / 134 assertions; final `scripts/php.cmd artisan test --compact` passed 487 / 6,506. Pint dirty check, `npm.cmd run build`, and `git diff --check` passed. The first full run exposed a write-method regression on the old URL redirect; it was narrowed to GET and the complete suite then passed. Vite retains previously known homepage/identity image warnings.

Files changed for this audit: `app/Modules/Identity/Http/Controllers/LocaleController.php`, `app/Modules/Membership/MembershipController.php`, `resources/views/components/header-locale.blade.php`, `resources/views/membership/index.blade.php`, `routes/web.php`, `resources/css/app.css`, `lang/en/member_membership.php`, `lang/ur/member_membership.php`, `tests/Feature/MemberMembershipTest.php`, `docs/CSS_ARCHITECTURE.md`, `docs/PROGRESS.md`, and this report. The ignored browser script and screenshots are in `.tools/`.
