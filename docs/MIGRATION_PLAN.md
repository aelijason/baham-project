# Incremental migration plan

This is a dependency plan for already specified scope, not authorization to implement future tasks. The schema register remains [DATABASE.md](DATABASE.md). Every feature must carry its own migrations, policy, input validation and tests. Preserve financial/audit records and stop when a required business decision is unresolved.

## Implemented foundation

- Laravel initial users/password-reset/sessions, cache/locks and jobs/batches/failed-jobs migrations from Task 2.
- Task 3 adds `users.role`: constrained member/agent/admin, member default, indexed. No existing migration was rewritten. Existing synthetic users remain members; no privileges assigned by seed. The down migration removes only that added index/column and is not run against the local data as part of setup.
- Account status and lifecycle states remain a later task because the registers do not enumerate all approved status transitions. No guessed status values were added here.

Day 02 Task 2 adds nullable encrypted birth_date, adult_declared_at, preview_consent_at and constrained en/ur locale to users through an additive migration. Existing rows receive no invented DOB/declaration. The local preview records no final legal-terms acceptance. Identity now owns the private registration birth date; reconcile the proposed profiles.birth_date entry before the Profiles task to avoid two inconsistent copies. Disposable SQLite fresh/rollback/forward checks passed; production MySQL remains unverified.

## Dependency order for later authorized tasks

| Stage | Tables / constraints to design with the feature | Approval or verification dependencies |
| --- | --- | --- |
| Account lifecycle | User status, adult/terms consent and email lifecycle fields | Approved lifecycle and consent rules; restricted privilege provisioning |
| Profiles and privacy | profiles/preferences unique user; private profile_media; explicit indexes/FKs | Visibility and optional-field consent; private storage authorization |
| Safety and verification | blocks unique pair, reports, restricted verifications, redacted audit | Retention/legal/provider and reviewer-access rules before real documents |
| Discovery | likes unique pair, genuine profile_views, saved profiles unique pair | Eligibility, blocked-user and anonymous-visitor privacy controls |
| Matching | match_requests; canonical matches unique low/high pair; unique participants | Request transition/expiry rules, approved scoring and disclosure consent |
| Catalogue and billing | packages/prices; orders, payments, webhook_events, refunds | Approved prices/tax/refund/provider rules; integer minor units, immutable price snapshots, event/idempotency uniqueness |
| Digital entitlements | subscriptions, credit_ledger, boosts | Expiration and approved credit conversion/expiry/refund rules; transaction/concurrency checks |
| Assisted service | agent_profiles, assignments, proposals, commissions, withdrawals | Suitable-proposal, milestone, payout and refund rules; reservation locks and duplicate-payout protection |
| Messaging | conversations, members, messages, notifications | Participant authorization, block/report and disclosure safeguards |

Saved profiles are explicitly specified in UI_UX.md but not separately enumerated in DATABASE.md; record this complementary requirement when that feature is authorized. No conflicting approved values were found; all proposed business decisions remain pending.

## Migration verification and release

Use disposable synthetic databases for fresh-install and migration rollback checks. Test the selected MySQL engine separately before relying on constraints, row locks, JSON, collations or concurrency; in-memory SQLite is a local test aid only. MySQL authentication is not configured in this task.

Keep migration definitions immutable and self-contained (the role migration uses literal stored values rather than importing an evolving enum). Add FKs and query indexes with each feature, use opaque public identifiers, and keep stored times UTC. Never cascade-delete financial/audit history. Define anonymization and lawful retention before deletion features.

No destructive local/production migration, hosting change or deployment is approved by this plan. Production schema changes require backup/restore evidence, a reviewed rollout/rollback strategy and owner approval under the existing launch gates.
