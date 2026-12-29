# Member notifications

## Current architecture

`member_notifications` is the normal member inbox. The additive table stores an event key, category, priority, recipient, optional actor and source IDs, read/archive timestamps, and a recipient-scoped deduplication key. It does not store message text, profile images, identity material, contact details, URLs, or financial data. `MemberNotifier` records only catalogued events and checks the existing encrypted profile notification preferences. Account and review events remain essential in-app notices. Business actions call it inside their existing database transaction; an aborted transaction leaves no notice. Notification persistence errors are logged without personal data and do not change a successful domain action. The recipient and source are rechecked before detail or navigation.

`NotificationCatalog` owns the event mapping and safe named-route destinations. English and Urdu titles and descriptions are rendered from translation keys at read time. The inbox and header use `NotificationQuery` for recipient, preference, source, and block restrictions. Detail additionally checks current source eligibility. The header polls its protected JSON feed every 30 seconds only while the tab is active. The feed also supplies authorized counts to an open inbox; when results change, the page offers a link to reload the list while preserving its filters. The existing account settings notification section remains the preference source. Unsupported delivery channels are not offered in the UI.

The functional audit found that a stale actor search-index row could remain queryable while detail visibility rejected it. `NotificationQuery` now resolves current actor eligibility and index freshness before count and pagination queries so this case does not leave ghost badges or empty pages. This requires per-actor source checks; large-inbox performance and MySQL concurrency remain unmeasured. The inbox returns a localized retry page with HTTP 503 on a notification database query failure, and the header feed returns a safe 503 JSON message.

The older `member_interaction_notifications` feed is retained because its existing records and tests may include mixed real and preview activity. The new store is written alongside it for current genuine interest and photo-request events. No uncertain legacy record is automatically imported. The old feed route remains for its existing records and links but is no longer the main navigation destination. It does not grant access to the new inbox.

No external channel, WebSocket, push permission, quiet hours, digest, automatic deletion, or live payment notice has been enabled. The owner chose to keep permanent dismissal disabled for now; no notification class is eligible for it. No retention period for notifications has been approved, and archiving preserves history. Financial and security audit records remain separate from inbox records.

## Connected events

| Source workflow | Recipient and event | Safe data and destination | Authorization |
| --- | --- | --- | --- |
| Interest request | Target: `interest_received`; sender: `interest_accepted` | Event and request ID; Interest Requests | Source action checks adult/profile eligibility, consent and blocks; detail checks current access. |
| Private photo request | Owner: `photo_requested`; requester: `photo_approved` or `photo_declined` | Event and request ID; Photo Access Requests | Source action checks request/grant rules; detail checks current profile access. No image or storage key is stored. |
| Identity submission/review | Member: `identity_submitted`, `identity_under_review`, `identity_approved`, `identity_rejected`, `identity_resubmission`, `identity_revoked` | Event and verification ID; Identity Verification | Existing local-only submission and authorized admin review gates remain. No images or review reason in inbox. Manual review language does not claim liveness or government verification. |
| Profile photo review | Member: `photo_review_approved`, `photo_review_rejected`, `photo_review_revoked` | Event and photo ID; My Profile | Existing local reviewer authorization remains. No photo bytes, URL or private notes in inbox. |
| Password change | Account owner: `password_changed` | Event only; Account Security | Current-password-protected action remains the source of truth. |

## Future integration contracts, not enabled

Each future producer should call `MemberNotifier` only after its authorized state transition. Recipients must be determined by the source module, not by request data. Template variables should be limited to approved non-sensitive display fields; until a privacy review, use generic text and a source ID only. Named routes must recheck access. The events below are planning contracts and do not imply live source workflows.

| Module | Current state and prospective event | Recipient / integration point / missing decision |
| --- | --- | --- |
| My Profile | Profile completion and reminder are present; no scheduled notification | Owner after an approved reminder rule and scheduler design. |
| Partner Preferences | Editor exists; recommendation alert not connected | Owner when a real recommendation source and preference policy exist. |
| Identity Verification | Local-only submission/review connected | Production collection and external delivery remain separately gated. |
| Search Profiles | Real search and current interest/photo actions connected | Do not infer that a search result is a recommendation event. |
| Recommended Matches | Coming-soon member route | Owner on a genuine new recommendation, subject to eligibility and ranking approval. |
| Interest Requests | Current request/acceptance connected | Decline, withdrawal, expiry and reminders need approved recipient/content rules. |
| Member Messaging | Preview conversation route only | Authorized participant on new live message, with no message body in external preview; live messaging/payment gates remain unresolved. |
| Saved Profiles | Search save action exists; member navigation still coming soon | No alert that another member saved a profile without explicit owner policy. |
| Profile Visitors | Coming-soon route | Owner only for permitted non-anonymous activity and approved membership visibility. |
| Private Photo Requests | Current request and decision connected | Revocation notification needs approved recipient and disclosure wording. |
| Unlocked Contacts | Coming-soon route | Both participants as applicable only after verified payments and separate disclosure consent; contact details never enter the payload. |
| My Membership | Coming-soon route | Purchaser on authoritative activation, change, expiry or renewal; live sales and expiry policy pending. |
| Personal Matchmaking | Preview-only agent/case flows | Assigned client on approved case/proposal milestones, with no internal notes or agent financial data; real service rules pending. |
| Payments & Transactions | Connected 2026-12-26: `payment_submitted`, `payment_approved`, `payment_rejected` (membership category, essential) | Payer only, after the authoritative submission or administrator decision; administrators get separate `admin_notifications` rows and queued outbox emails. Proof images and rejection reasons are never placed in the inbox payload. |
| Account Settings | Password change connected | Owner on other security changes only after corresponding real action and essential-delivery policy. |
| Help & Support | Public contact page, no member ticket workflow | Ticket owner on a real response/status transition, after ticket model and access rules exist. |
| Admin Dashboard | Local identity and photo review actions connected | Administrator decisions notify only affected member; other admin workflows have no member event integration. |
| Agent Dashboard | Account/status landing, no real assignment workflow | Assigned client or agent only after scoped permissions, consent, and real assignment events exist. |
| System Announcements | No announcement publisher | Members selected by approved audience and marketing consent; administrator publishing and unsubscribe rules pending. |

## Release and acceptance limits

Automated feature tests cover owner scope, filters, read/archive, rollback, unavailable source and database error states, plus existing interest/photo workflows. An isolated Edge test exercised the inbox at seven English viewport widths and two Urdu mobile widths, with browser screenshots in an ignored temporary directory. Owner browser acceptance, large-inbox performance, MySQL concurrency, legacy-record classification and future producer contracts remain to be verified before calling the module accepted. The local Docker database was backed up and the additive migration applied after the first browser 500, as recorded in PROGRESS.md. Permanent dismissal remains disabled by owner decision. Production deployment and external delivery are not authorized.
