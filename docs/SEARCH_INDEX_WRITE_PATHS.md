# Search index application write paths

Search projections are not authorization. Search and direct profile access recheck current eligibility, privacy, source values and bidirectional blocks. The scheduled `baham:rebuild-profile-search` command reconciles out-of-band changes when the Laravel scheduler is running; stale dated rows are also reconciled when search is opened.

| Application operation | Synchronization or reason no projection update is needed | Verification |
| --- | --- | --- |
| Registration | New account starts unverified and cannot qualify. Email verification updates the User model. | Identity and profile eligibility tests. |
| Email verification, adult declaration/date, member role, suspension or restoration | The User updated event calls `ProfileSearchIndex::refresh` for changed eligibility attributes. Query-time eligibility also checks current values. | ProfileSearchIndexTest verifies index and actual search results for email, suspension, adult declaration and birth-date transitions. |
| Profile creation, section updates, privacy, pause and disclosure changes | `ProfileEditor::save` calls refresh within its transaction after saving profile and encrypted details. | ProfileSearchIndexTest checks visibility and consent; CompleteProfileTest covers disclosure controls. |
| Legacy profile update | `ProfileController::update` calls refresh within the write transaction. | ProfileSearchIndexTest checks private/visible transitions. |
| Photo upload/replacement/removal | MemberPhotoController calls refresh within the owning transaction. A pending upload does not itself grant eligibility. | MemberPhotoTest and ProfileSearchIndexTest. |
| Photo approval/rejection/revocation | AdminPhotoReviewController calls refresh within its review transaction. | ProfileSearchIndexTest checks approval makes a consented profile searchable and revocation removes it; admin photo review tests cover decisions. |
| Primary photo selection | Bulk updates only `is_primary`, which is not an eligibility condition or indexed value. Approved status remains unchanged. | MemberPhotoTest covers primary and ownership. |
| Identity review | IdentityVerificationController explicitly refreshes after its bulk `identity_verified_at` update. Badge filtering uses the current review record, not a stored badge in the index. | ProfileSearchIndexTest verifies that rejection and approval leave an otherwise eligible profile searchable; identity verification is not a discovery requirement. |
| Publication consent grant/withdrawal | PublicationConsentController calls refresh in its transaction. | ProfileSearchIndexTest checks grant with pending photo, subsequent approval and withdrawal. |
| Deactivation | User event refreshes; MemberSecurityController also refreshes after its bulk visibility change. | ProfileSearchIndexTest verifies the deactivation endpoint removes the index row and search result. |
| Reactivation | User updated event refreshes; deactivation intentionally made visibility private, so reactivation does not publish the profile. | ProfileSearchIndexTest verifies login/reactivation leaves the profile unindexed and absent from search. |
| Account deletion | The `profile_search_index.user_id` foreign key cascades on user deletion. User/account deletion services remove private data and the user. | ProfileSearchIndexTest verifies the deletion service removes the row and search result. |
| Partner preferences | Not stored in the candidate search projection. Disclosure and preference application load current records and permissions on each request. | SyntheticProfileSearchTest and ProfileDisclosureInventoryTest. |
| Blocks and unblocks | Not stored in the projection. Search and direct access check current bidirectional block records. | ProfileSearchIndexTest and MemberBlocks tests. |

These are the identified application-controlled paths. Photo upload, replacement and primary selection have separate feature tests; the index-specific lifecycle tests above do not exercise every possible photo transition end to end. External SQL changes do not fire model events and are covered by scheduled reconciliation and fail-closed query-time checks, not database triggers.
