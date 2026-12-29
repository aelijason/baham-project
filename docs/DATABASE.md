# Proposed schema and invariants

2026-12-26 payments audit: the unique index on `payment_transaction_claims (method, normalized_transaction_id)` now has the explicit name `payment_txn_claims_method_txn_unique`. The generated name was 67 characters, over MySQL's 64-character limit, so the migration failed on MySQL. This edits the not-yet-released, uncommitted migration; the local SQLite database already has the generated name, which SQLite accepts, and no data changes. A test keeps every payments index name within 64 characters. With this fix both payments migrations run on MySQL 8.4. Pre-existing, unrelated migrations still fail on MySQL for the same reason (`2026_12_03_000011_create_image_verification_prototype`, `2026_12_04_000038_create_synthetic_assisted_proposals`, `2026_12_11_000009_create_member_interaction_notifications`, `2026_12_20_000001_create_member_notifications`), so a full `migrate` cannot yet finish on MySQL; they are not changed here.

2026-12-26 payment receipts (additive `2026_12_26_000002_create_payment_receipts`): `payment_receipts`. Columns: unique receipt number, unique `payment_order_id` (restrict), the approved `payment_submission_id` (restrict), `user_id` (null on delete), and a JSON snapshot. The snapshot holds the member name at approval, plan, months, method, account title, transaction ID, PKR minor amounts and the verification time, plus `issued_at`. Receipts are immutable and issued inside the approval transaction. Receipt downloads add `receipt_downloaded` rows to `payment_events`. Receipt emails reuse `payment_mail_outbox` (template `member_receipt`, deduplicated per order per ten-minute window).

2026-12-26 manual payments (additive `2026_12_26_000001_create_manual_payments`): `payment_accounts` (method, title, number, optional IBAN/bank, instructions, active flag) with append-only `payment_account_events`; `payment_orders` (unique reference, service, plan, months, JSON price snapshot, integer PKR minor amount/discount/total, status, expiry); `payment_submissions` (one row per attempt, JSON account snapshot, transaction ID, encrypted optional sender, private encrypted proof key/type/size, review fields); `payment_transaction_claims` (unique method + normalized transaction ID, bound to the claiming order); `payment_events` audit; `member_subscriptions` (unique order, plan, start/end); `admin_notifications` (recipient-scoped dedupe); `payment_mail_outbox` (unique dedupe key, status). Financial rows use restrict or null-on-delete foreign keys so account deletion keeps them with a null member reference; proof-file retention after deletion is an open owner decision.

2026-12-20 normal member notifications: additive `member_notifications` UUID-keyed table; recipient user FK cascades on account deletion, optional actor user FK nulls on deletion, fixed event/category/priority/source identifiers, recipient-scoped unique dedupe key, read/archive/dismiss timestamps, and recipient/status/date indexes. No private payload, arbitrary URL or external-delivery record. The older `member_interaction_notifications` table and its records are preserved; there is no automatic backfill of uncertain preview history. See [NOTIFICATIONS.md](NOTIFICATIONS.md).

**Owner decision, 12 December 2026:** The current development policy is in [OWNER_DEVELOPMENT_POLICY.md](OWNER_DEVELOPMENT_POLICY.md). Historical synthetic-only manual development requirements are superseded; existing code restrictions remain until safely changed and verified. Security, consent, preservation of real data, and production release safeguards remain required.
## Synthetic report reviews
`synthetic_report_reviews` records one fictional review per synthetic report, with the reviewing synthetic administrator and time. It does not resolve a real complaint or send notifications. It was introduced during interrupted Day 12 work and checked during Day 13 regression testing.
## Synthetic administrator overviews
`synthetic_admin_overview_events` records the synthetic administrator, viewed section and timestamp whenever the read-only account, fictional-report, finance overview, test audit report or CSV export is opened. These access records contain no account email, report content or private identity data. The normal application has no event editing endpoint; this is not tamper-proof production audit storage.
## Synthetic withdrawal preview
`synthetic_withdrawals` holds fictional agent, integer test units, unique request key, simulated state and optional fictional marker. `synthetic_withdrawal_events` records the administrator and simulated transitions transactionally. Pending, approved and simulated paid entries reduce available test commissions; cancelling a pending entry releases its reservation. A cleared test commission cannot be reversed when doing so would consume reserved or simulated paid units. Shared agent-row locks serialize balance mutations on databases that support row locking; concurrent MySQL behavior is not yet verified. These tables do not represent real money, actual payout references or approved payout rules.
## Image-verification prototype — automated tests only
The additive prototype migration creates isolated image_verification_prototypes, image_verification_prototype_files and image_verification_prototype_events tables. Prototype images are re-encoded, encrypted and stored privately with random keys; view/review/removal events record an actor and subject without image content. The guarded local preview only accepts the exact server-generated sample image and synthetic accounts; automated tests use generated JPEG/PNG images. No real identity verification or real-data collection is enabled. Deletion of test images is best effort across filesystem/database boundaries and can require retries; backups, retention, immutable audit and production deletion remain undesigned. These tables are not the approved live verification schema. Synthetic local administrator creation events have a separate synthetic_admin_events table.

## Synthetic image review — local preview
The synthetic_review_images table holds encrypted private storage keys for server-generated sample images, uniquely by test submission and position; synthetic_image_access_events records test reviewer, record, position and time for successful reads. Only synthetic preview members may generate their own sample images and only synthetic preview admins may view them. No user image upload or camera capture is connected. Rejected test images can be removed by their owner before resubmission; review and access history are retained. File deletion and database changes are not atomic across storage and the database; retries tolerate already-missing files, and production cleanup/reconciliation requires a separate design.

The local synthetic verification preview records an optional `method` (face or cnic); earlier test records retain null. It requires three submitted copies of the exact fixed synthetic marker for face, or two for CNIC, and stores one representative marker rather than identity images. These test choices and approval are not evidence of real capture or verification.

## Day 03 Task 3 — local test deletion request
The additive deletion_requests table stores one local test request per user with its original request timestamp and a foreign key. It does not delete the user, files, sessions, profiles or audit records and does not imply completion or a live retention policy. Duplicate submissions preserve the first request. A future real deletion workflow must resolve processing, retention, backups, legal holds and audit handling before use with real data.

## Day 03 Task 2 — test-only synthetic verification foundation
The isolated synthetic_verifications migration provides a unique user record, pending/approved/rejected test status, private fixture key and latest synthetic reviewer/time. The local/testing preview accepts only a fixed generated marker via an authenticated upload route and is not a real verification record, identity evidence or eligibility status. Arbitrary documents/video are rejected; PHP may temporarily receive an attempted multipart upload before validation. Real retention must implement the owner's instruction to retain records until account deletion, including a reviewed treatment of backups, holds and related legal requirements.

The synthetic_review_events table records each successful synthetic reviewer decision, reviewer, subject record and timestamp in the same transaction as the state transition. Resubmission leaves prior events intact. The normal service exposes no update/delete operation for events; a privileged database operator can still modify them. This is test-only history, not a tamper-proof production audit, document-access log or approved retention/deletion implementation.

## Day 03 Task 1 — local profile and preferences
The additive profiles/preferences migration creates one row of each kind per user (unique foreign key), with no duplicate birth date. Identity's encrypted `users.birth_date` remains the sole birth-date source. Profile fields and preference strings are draft inputs, not identity verification or discovery data. Visibility defaults private and records the member's choice for a future, separately authorized discovery feature. No endpoint exposes profile data to other users. The local preview requires verified member authentication; staff delegation is not implemented.

`completed_at` is a provisional form-completion marker derived server-side from all eight personal fields plus the existing birth date and adult declaration. It is cleared when a required field is removed. It does not mean identity approval or discovery eligibility. Partner age bounds must be supplied together and ordered, both at least 18. Existing synthetic users are not given invented data or declarations. Future discovery must independently enforce visibility, adult/identity verification, account state and privacy policies; it must not rely on this timestamp alone.

## Day 02 Task 2 account fields — implemented locally
The additive `2026_12_03_000004_add_account_declarations_to_users_table` migration adds nullable encrypted `users.birth_date` (text storage), nullable `adult_declared_at`, nullable `preview_consent_at` and constrained `locale` (en/ur, default en). Existing synthetic rows retain null declarations; no consent or birth date is invented for them. These private fields are hidden from User serialization and excluded from mass assignment. Registration assigns only server-validated values; roles and verification timestamps cannot be submitted by clients.

The birth date is held by Identity for registration age validation until the Profiles task is designed. Reconcile the proposed profiles.birth_date field with this existing source before implementing it; do not create two inconsistent authorities or move/reveal the value silently. Preview consent is explicitly not acceptance of final terms. Future live legal consent needs an approved, versioned record. Locale changes update only the authenticated principal's validated preference plus session locale; no user ID is accepted for this action. No profile, document or financial tables were added by Task 2.

Recovered owner decisions (2026-12-03) affect later schema design, not this task's migrations: English/Urdu locale persistence strategy is still to be chosen; staff profile assistance needs scoped, revocable consent and named-actor audit without request/match-response delegation; member-to-member message authorization depends on both confirmed match payments, while contact/photo consent remains separate. Existing schema entries are incremental proposals, not evidence these controls exist. See MASTER.md and SECURITY.md before the relevant feature. No new staff role, table or field is approved or implemented by this note.

Use bigint primary keys, timestamps, foreign keys and explicit indexes. Public identifiers should be opaque. Use UTC timestamps; display Asia/Karachi initially. All tables below are proposals to implement incrementally.
- users: email unique, password hash, role, status, email_verified_at; roles member/agent/admin; admin creation restricted.
- profiles: user_id unique FK, display_name, birth_date, gender, country_code, city, marital_status, education, occupation, bio, visibility, completed_at.
- preferences: user_id unique, age_min/max, gender preferences, locations, education, marital preferences, languages; validate ranges.
- profile_media: user_id, private storage key, visibility, moderation status; never public disk.
- verifications: user_id, status, private ID/selfie keys, reviewer_id, reviewed_at, reason, retention_due_at; restrict reviewer access.
- blocks: blocker_id, blocked_id unique pair; reports: reporter_id, subject_type/id, reason, status, reviewer_id.
- likes: actor_id,target_id unique; profile_views: viewer_id,target_id, viewed_at; index target/time; honor anonymous entitlement.
- match_requests: sender_id,recipient_id,status,expires_at; prevent duplicate pending requests transactionally.
- matches: user_low_id,user_high_id unique, status; enforce canonical ordering; match_participants: match_id,user_id unique, payment status derived from order, contact_consent_at, photo_consent_at, revoked_at.
- packages: code unique, kind, duration_days, proposal_target, entitlements JSON, active; prices: package_id,country_code,currency,amount_minor,active, effective_at.
- orders: user_id, package_id nullable, match_id nullable, purpose, amount_minor,currency,status, price_snapshot JSON, idempotency_key unique; payments: order_id,provider,provider_reference unique, status,amount_minor,currency; webhook_events: provider,event_id unique, processing_status; refunds: payment_id,amount_minor,status,provider_reference.
- subscriptions: user_id,order_id unique, starts_at,ends_at,status; credit_ledger: user_id,order_id nullable, signed units, reason, unique event key; boosts: user_id,order_id unique,starts_at,ends_at.
- agent_profiles: user_id unique, approval_status, experience, display_photo; assignments: agent_id,client_id,order_id, status, starts_at,ends_at; proposals: assignment_id,candidate_id,status, reviewed_at; unique assignment/candidate.
- commissions: agent_id,assignment_id,milestone_key unique per assignment,amount_minor,currency,status; withdrawals: agent_id,amount_minor,currency,status,payout_reference unique nullable; reserve balance transactionally.
- conversations: context_type/context_id; conversation_members: conversation_id,user_id unique; messages: conversation_id,sender_id,body,created_at; notifications: Laravel database notifications; audit_logs: actor_id,action,subject_type/id,redacted_metadata,created_at.
Use policies on every object, transactions and row locks for financial transitions, unique constraints for retries. Index discovery filters and foreign keys. Avoid cascading deletion of financial/audit records; define lawful retention and anonymization. No real personal data in seeds.
# Guided capture preview sessions (2026-12-03)

`guided_capture_sessions` stores a UUID, member reference, synthetic-preview acknowledgement, expiry, cancellation and timestamps. It contains no photographs and does not establish identity consent or verification. Expiry blocks use but does not delete the row; account deletion cascades via the foreign key. Cleanup of expired session metadata remains deferred.

# Day 04 isolated synthetic eligibility fixtures (2026-12-03)

`discovery_fixtures` and `discovery_fixture_blocks` are separate fabricated test records, unrelated to user accounts, identity approval or real member blocks. Their flags simulate active, visible and approved states; they are not production eligibility. The guarded query returns a minimal field list and requires reciprocal exact fixture values, compatible age ranges and no block in either direction. No route or data-entry endpoint is provided. Actual profile and identity data must not be mapped to these tables without a separately authorized design and security review.

# Synthetic scoring inputs (2026-12-03)

Fictional discovery fixtures have optional location, education, marital-status and language values and corresponding preferences. They are separate from real user profiles and contain no personal data. Synthetic scoring normalizes only available comparisons and explains included factors; age compatibility has already been enforced by the synthetic eligibility query. Owner approved the default weights for the synthetic preview only.

# Synthetic discovery sample group (2026-12-03)

`fixture_key` identifies the fixed demo viewer and examples; `fixture_group` isolates that set from other fictional fixtures. The additive migration creates example rows only in local/testing, without linking them to users. The route selects a fixed demo viewer and returns only the approved synthetic scoring output; it never joins real profile or verification tables.

# Synthetic discovery interactions (2026-12-03)

`synthetic_discovery_likes` uniquely links a synthetic test account and example fixture. `synthetic_discovery_views` stores explicit example-open actions with the test account, fixture and timestamp. Both cascade on deletion of their test account or fixture and are separate from real likes, views and visitor entitlements. No real member interaction or visitor identity disclosure is enabled.

# Synthetic request and match simulation (2026-12-03)

`synthetic_match_requests` and `synthetic_matches` connect a synthetic test account to a fictional fixture, not two real members. Unique keys enforce one test request and one simulated match per typed pair, and match creation is transactional. The owner selected a 30-day synthetic expiry; expired pending records are treated as expired at read and persisted as expired on a later decision attempt. There is no background expiry sweep. These tables grant no messaging, payment, or private-information access.

# Synthetic safety and notifications (2026-12-03)

`synthetic_account_blocks`, `synthetic_fixture_reports` and `synthetic_request_notifications` belong to individual test accounts and fictional fixtures/requests, not real member safety operations. Report reasons are fixed test values. Notifications are transactional generic test-event records, unique per request and event; no email or external delivery is enabled. Fixture blocking is scoped to the test account and does not delete prior requests or matches.

# Automated-test conversation foundation (2026-12-03)

`synthetic_chat_payment_fixtures` contains fabricated test-only flags for a synthetic match; they do not represent payment confirmations and have no HTTP creation endpoint. `synthetic_chat_messages` stores fictional test text for a synthetic match and authenticated test author. Conversation access is allowed only in the automated testing environment and additionally requires both fixture flags, match ownership, accepted request, eligibility and no block. The tables are separate from real payments and real member messaging.

# Synthetic notification read state (2026-12-03)

`synthetic_request_notifications.read_at` records an explicit owner action for a fictional test notification. Null means unread; opening the list does not mark it read. An index supports owner-scoped unread counts. This field is separate from real-member notifications.

# Synthetic payment foundation (2026-12-03)

`synthetic_payment_orders`, `synthetic_payment_records` and `synthetic_refund_records` are isolated automated-test fixtures with integer minor amounts and three-letter fixture currency fields. Only a synthetic order fixture has an application creation service, restricted to automated testing and matching fictional ownership; there are no payment/refund or checkout endpoints. The provider interface is bound to a disabled adapter. These rows are not real financial records, provider results, payment confirmations or authorization for messaging.


# Synthetic webhook event fixtures (2026-12-03)

`synthetic_webhook_events` records synthetic event UUIDs, associated fixture orders and fingerprints, without raw payloads or signatures. A unique order index on `synthetic_payment_records` allows at most one simulated payment record per fixture order. Processing exists only in automated testing and neither verifies real provider events nor grants chat access.

# Synthetic bank transfer review fixtures (2026-12-03)

`synthetic_bank_transfer_references` associates each fixture order with at most one unique reference. `synthetic_bank_transfer_reviews` records synthetic administrator comparisons and outcomes. These records are restricted to automated tests and do not confirm real payments or authorize messaging. Reference compatibility with bank transfer fields is not established.

# Synthetic payment method visibility (2026-12-03)

`synthetic_payment_methods` stores test-only visibility switches for four fixed method labels. `synthetic_payment_method_events` records administrator changes. These tables contain no bank or wallet details and do not enable real payments.

# Synthetic disclosure consent fixtures (2026-12-03)

`synthetic_disclosure_consents` holds separate fictional viewer/example flags for contact and photo sharing, defaulting to false. The test-only policy also requires both fictional payment flags and existing match and block authorization. These flags do not record real consent or authorize release of real data.

`synthetic_consent_events` records changes by the owning synthetic account to its own fictional consent choices. No test-member route can change the fictional example's consent, and the records are not real consent.

# Synthetic bank preview orders (2026-12-03)

`synthetic_bank_preview_orders` uniquely associates a fictional match with a fictional order used by the guarded local preview. References and comparison events use the existing synthetic bank tables. These fixtures neither record actual bank activity nor confirm payment.

`synthetic_payment_simulations` contains separate viewer/example demonstration switches for each fictional match. These switches are distinct from chat authorization flags and financial records, and never establish real payment or unlock messaging.

# Synthetic subscription fixtures (2026-12-04)

`synthetic_subscriptions` records fictional package names and start/expiry timestamps for automated test accounts. It has no HTTP creation path or real subscription authority. The test-only entitlement policy does not provide access to real member data.

# Synthetic credit ledger (2026-12-04)

`synthetic_credit_entries` stores signed fictional unit changes with a per-test-user unique UUID. The automated-test-only ledger serializes changes using the test user row, rejects negative resulting balances, and does not represent money or real credit balances.

# Synthetic boost fixtures (2026-12-04)

`synthetic_boosts` stores fictional cost and time snapshots with a unique associated test ledger entry and per-user UUID. The service is restricted to automated testing and has no configured default cost or duration, no ranking effect and no live purchase authority.

`synthetic_direct_boost_previews` stores owner-scoped fictional seven-day preview periods separately from credit entries and payment records. It records neither a payment nor a real boost entitlement.

# Synthetic regional prices (2026-12-04)

`synthetic_regional_prices` stores fixed fictional region labels, test currency tokens and integer test amounts. `synthetic_regional_price_events` records test administrator edits. They do not configure real country prices, approve a region or authorize purchases.

`synthetic_regional_discounts` and `synthetic_regional_discount_events` store fictional discounts and test administrator changes. `synthetic_regional_order_snapshots` stores testing-only immutable-by-application fixture amounts; no HTTP creation path or real order/payment authority exists.

# Synthetic assisted assignments (2026-12-04)

`synthetic_assisted_agents`, `synthetic_assisted_assignments` and `synthetic_assisted_events` contain fixed fictional agent/client/package identifiers and synthetic admin decisions. They do not create real agent accounts, grant access to member records, or establish a commercial assignment.

`synthetic_assisted_candidate_consents`, `synthetic_assisted_proposals` and `synthetic_assisted_proposal_events` record fictional administrator-simulated proposal actions. They are not real candidate consent, real proposals, matches or payments.

`synthetic_agent_change_requests` holds at most one fictional pending request per example client; `synthetic_agent_change_events` records test administrator simulations and clears. These records do not alter real assignments or notify real people.

# Synthetic commission fixtures (2026-12-04)

`synthetic_commissions` and `synthetic_commission_events` store fictional milestone amounts and administrator-simulated status changes. Test units are not currency, earnings, real ledger balances or payout authorization.

## 2026-12-05 — Registration choices
Additive migration `2026_12_05_000002_add_registration_choices_to_users` adds `users.profile_created_for` (default myself for existing self-registration accounts), encrypted nullable text `candidate_role`, nullable `registration_notices_acknowledged_at` and `registration_notice_version`. New registration requires a supported relationship and groom/bride selection, with no inferred value for existing candidate roles. Candidate name and birth date use the existing name and encrypted birth_date columns; the account manager uses the email and optional phone. Phone input is parsed with its selected region and stored encrypted in E.164 form; format validity does not verify ownership. The new fields are hidden from model serialization and not mass assignable. The recorded notice version is explicitly draft, not an approved legal agreement. The migration was applied to the existing local SQLite database without deleting data.


### 2026-12-05 - Email verification code challenges
Additive migration 2026_12_05_000003_create_email_verification_codes_table creates email_verification_codes: user_id primary/foreign key with cascading deletion; email_digest and code_digest (HMAC-SHA256 with the application key, not plaintext code/email); expires_at, resend_available_at and attempts. At most one current challenge per user. Successful verification deletes the row; expiry leaves an unusable row until resend or user deletion. No raw code, identity document or photograph is stored here. The migration was applied to local SQLite without deleting existing records.

Real-member profile/settings connection (2026-12-05): existing profiles and preferences tables now support owner-authorized private real-account drafts in account/SMTP mode as well as prior synthetic tests. No schema migration was required. Existing deletion_requests records a single authenticated member review request; it is not a deletion job or completed erasure. Password changes update the existing hashed users.password, rotate remember_token and remove outstanding password_reset_tokens for that email. The completion calculation matches the existing eight basic fields plus registration birth date/adult declaration. Profile data remains owner-scoped and is not published by this change.

### 2026-12-05 - Local administration access audit
- Migration 2026_12_05_000004_create_admin_access_events_table is applied locally. admin_access_events contains id, actor_id (users FK), nullable member_id (users FK, null on deletion), action (32 characters) and indexed occurred_at. Actor deletion is restricted by the FK. No email, search query, IP, OTP, document or credential data is copied into this audit table.
- Admin counts/search/details reuse users, profiles, preferences and deletion_requests. No member data mutation or destructive migration is included.

### 2026-12-05 - Complete member profile and account security schema
Additive migrations 2026_12_05_000005/000006/000007 were applied to local SQLite. member_profile_details has unique cascading user_id and encrypted:array long-text data for section values, consent timestamps and saved preferences. Authoritative account name/encrypted DOB/candidate choice/contact and existing basic profile/preferences columns are synchronized without changing role or approvals. member_profile_events records user ID, section, action and time only. member_profile_photos uses UUID IDs, cascading owner FK, private encrypted storage key, primary flag, pending status and timestamps; keys are hidden and binaries are outside the public filesystem. member_security_settings has unique cascading user_id, encrypted secret/pending_secret/recovery_hashes, pending expiry, confirmed time and last consumed TOTP counter. Recovery values are password hashes, not raw codes. users.member_deactivated_at is nullable timestamp and member_security_version is a nullable 40-character random session invalidation value; both are hidden and not mass assignable. Older user rows require no fabricated security/identity approval. Recovery-code plaintext is displayed once using encrypted session flash; it is absent from tables, logs, exports and audit metadata. No destructive migrations or real-user fixture changes.

2026-12-06 retired location fields: data-only migration 2026_12_06_000001 removes native_country, hometown and raised_overseas from existing encrypted member_profile_details location JSON, as expressly requested by the owner. It preserves all other values and timestamps, skips unchanged records and is idempotent; down cannot reconstruct removed personal values. No schema/table removal. Applied locally only.

2026-12-06 culture register expansion reuses encrypted member_profile_details JSON; no schema migration is needed. culture.ethnicity is now an array; existing scalar values are wrapped when rendering and retained on the next owner save. culture.religious_traditions stores multiple approved or bounded self-described strings; caste remains one bounded string. cultural_values and updated practice/family/language options use the same encrypted section. family.family_type stores the family-system choice; lifestyle.religious_diet is an array with dietary_consented_at. No raw custom helper input is persisted. Existing fields, events and canonical language summary are retained; no bulk data rewrite or destructive migration.

2026-12-06 education and employment completion: highest education remains on profiles.education; required employment_status is stored in encrypted member_profile_details.data career JSON. Profession and job details stay in that encrypted JSON and are optional. Income controls are deferred and are not accepted in section submissions. No schema migration is needed. Completion uses the seven existing profile columns plus employment status and the two registration declarations (10 total).


## Identity verification submissions (2026-12-07)
`identity_verifications` stores one member request, selected method, explicit consent timestamp/version, pending/approved/rejected state, reviewer and decision metadata. `identity_verification_files` stores private encrypted-file keys and image positions, never image bytes. `identity_verification_events` records submission, individual image views, and review decisions without image contents. Deleting a user cascades their verification, image-key, and verification-event rows; reviewer references become null when that admin is deleted. The User deletion hook removes associated private image files. This hook is not an end-user account deletion flow, does not guarantee removal from backups, and does not erase unrelated account-linked data; collection remains gated on a verified deletion/backup lifecycle.
## 2026-12-08 - Local identity workflow and account deletion
The additive identity migration creates per-member identity_verifications, private identity_verification_files and identity_verification_events. Verification rows/files/events cascade with member deletion; reviewer/actor references are nullable so reviewer deletion does not orphan the request. Submitted images are preprocessed, encrypted with the application key and stored on the non-public local disk. Local account deletion requires a verified member, current password and explicit confirmation; it removes that member's identity rows, identity/profile-photo files, profile/preferences, deletion request and related local preview data in one database transaction. Focused tests cover the rows/files. Backup copies are outside this deletion operation. No destructive migration or production database operation was performed for this task.
2026-12-11 synthetic member reporting: additive local-only report and report-event tables store reporter/target references, reason, lifecycle and encrypted optional report description/moderator notes. They cascade on account deletion; retention, production audit immutability and production moderation release remain unresolved. Production discovery/reporting are not enabled.

2026-12-11 synthetic interaction notifications: the additive member_interaction_notifications table stores recipient/actor IDs, a fixed event key, an interaction ID, read time and creation time. It contains no message or profile details and cascades on account deletion. Delivery is local/testing synthetic-only, transactional with source actions, deduplicated and preference-aware; current eligibility and blocks are checked when displayed. Production notification retention and external delivery remain outside this preview.
