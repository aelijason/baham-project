# Search Profiles V1 design inventory

**Owner decision, 12 December 2026:** Normal-account functionality is now the target; the synthetic-preview descriptions below describe current implementation, not an ongoing owner requirement. See [OWNER_DEVELOPMENT_POLICY.md](OWNER_DEVELOPMENT_POLICY.md). Browser acceptance remains unverified.

Implementation status describes the current normal-account implementation and its known gaps. None of the entries has passed browser-based visual, responsive, keyboard or Urdu RTL acceptance. Membership and payments are separate deferred modules; production readiness remains unverified.

The sidebar points to Search Profiles for normal members. The route checks active, verified adult account access; candidate discovery additionally requires current profile eligibility and consent. Browser acceptance remains required.

Latest implementation note: saved-search edits replay validated filters after a temporary write failure; photo request conflicts now show a localized 409 page; notification-list failures show a sanitized retry page. Photo decline and revoke rollback are covered by failure-injection tests. Narrow-screen wrapping and dialog sizing were improved at source level; this does not establish browser acceptance. The detailed statuses below remain subject to the listed privacy restrictions and browser verification.

The approved profile fields and intentional privacy exclusions are now enumerated in [SEARCH_PROFILE_FIELD_INVENTORY.md](SEARCH_PROFILE_FIELD_INVENTORY.md). Automated tests cover the optional disclosure allowlists and consent withdrawal; browser acceptance remains pending.

| # | Requirement | Implementation status |
| --- | --- | --- |
| 01 | Main Search Profiles — grid | Implemented, awaiting browser verification. |
| 02 | Search Profiles — list | Implemented, awaiting browser verification. |
| 03 | Basic search filters | Implemented, awaiting browser verification. |
| 04 | Advanced search filters | Implemented, awaiting browser verification. |
| 05 | Applied filters and results | Implemented, awaiting browser verification. |
| 06 | Search by profile ID | Implemented, awaiting browser verification. |
| 07 | Sorting options | Implemented, awaiting browser verification; newest and age sorts are available. |
| 08 | Saved searches | Implemented, awaiting browser verification. |
| 09 | Save search dialog | Implemented, awaiting browser verification; native dialog enhances the fallback form. |
| 10 | No search results | Implemented, awaiting browser verification. |
| 11 | Search loading state | Implemented, awaiting browser verification; server-rendered initial requests have no DOM to update before the response. |
| 12 | Search error and retry | Implemented, awaiting browser verification; query-failure retry preserves filters. |
| 13 | Complete member profile details | Authorized fields mapped in SEARCH_PROFILE_FIELD_INVENTORY.md; unapproved fields and free-text About Me intentionally private. Browser verification pending. |
| 14 | Personal, family and professional information | Authorized structured fields mapped and opt-in coverage tested; other fields intentionally private. Browser verification pending. |
| 15 | Partner preferences and expectations | Authorized structured preferences mapped and opt-in coverage tested; free-text expectations intentionally private. Browser verification pending. |
| 16 | Private photo gallery locked state | Implemented, awaiting browser verification. |
| 17 | Request photo access dialog | Implemented, awaiting browser verification; native dialog enhances the confirmation form. |
| 18 | Photo access request pending | Implemented, awaiting browser verification. |
| 19 | Authorized photo gallery | Implemented, awaiting browser verification. |
| 20 | Send interest confirmation | Implemented, awaiting browser verification; native dialog enhances the confirmation form. |
| 21 | Interest sent and pending | Implemented, awaiting browser verification. |
| 22 | Save and unsave profile | Implemented, awaiting browser verification. |
| 23 | Membership restriction dialog | Deferred: real membership entitlement and payment rules are not implemented; no simulated restriction is presented as active. |
| 24 | Report profile dialog | Implemented, awaiting browser verification; native dialog and fallback exist, with server validation and confirmation. |
| 25 | Block profile confirmation | Implemented, awaiting browser verification; native dialog enhances the confirmation form. |
| 26 | Profile unavailable state | Implemented, awaiting browser verification; neutral 404 exists. |
| 27 | Responsive mobile search, filters and profile details | Source-level responsive layout, RTL selectors and mobile filters are implemented; owner browser, mobile, keyboard and Urdu RTL acceptance remains outstanding. |

## Search Profiles UI/UX correction (2026-12-13)

The source implementation was refined for compact eligibility status, an age-range dropdown with synchronized numeric/range inputs, filter tabs and chips, immediate sort/view/page-size submission, Laravel-numbered pagination, responsive authorized-data cards, and a structured member-detail overview. Page sizes are limited server-side to 10, 20, 30 or 40, with 20 as the default. A member-selected public alias is shown only when its visibility setting permits it and it does not reproduce the account name; otherwise cards show the privacy-safe member label. Protected images continue to use the existing viewer-authorized image endpoint.

The member-detail view uses only currently mapped and authorized structured information. It does not yet include an embedded gallery projection or membership card because the search service does not currently provide those authorized datasets; additional granted photos remain available through the existing photo-gallery route. Browser visual, mobile, keyboard and Urdu RTL acceptance remains pending. Requirement 27 is source-responsive but not browser-accepted.