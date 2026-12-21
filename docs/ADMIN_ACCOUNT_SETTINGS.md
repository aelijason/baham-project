# Administrator account settings

The existing account settings page has separate personal information, security,
active sessions and personal activity URLs. Name changes require the current
password and are audited. Password changes and signing out other sessions use
the existing implementation. Individual database-backed sessions can be
revoked after password confirmation; session references are keyed hashes and
are scoped to the current administrator. Session creation times are not
available in the existing sessions table.

Personal activity is read-only and restricted to the current administrator's
existing access events. It is paginated and supports search, categories, exact
event-key and date filters; outcome data is not yet implemented. Audit records do
not contain passwords or session identifiers.
Session management is unavailable when the configured session storage is not
the supported database connection.

Administrator phone numbers use the existing encrypted contact field and must
be entered in international format after password confirmation. Phone numbers
are not verified. Per-admin timezone, date/time format and activity page size
are stored in admin_display_preferences and applied to the sessions and
activity screens. The table page size also applies to member, deletion request
and access-audit tables. Migration 2026_12_18_120000_create_admin_display_preferences
was applied to the local database; other environments require their normal
reviewed migration process. See the dashboard preference coverage below for
the currently supported pages and sidebar behavior.

Administrator MFA uses its own encrypted admin_mfa_settings table and login
challenge, reusing the member security service only for TOTP replay checks and
hashed one-use recovery codes. Existing administrators can enroll from Account
Settings > Security after confirming their password, scan the QR code or enter
the setup key, and confirm an authenticator code. Ten recovery codes are shown
once; store them securely offline. Use one at the sign-in challenge if the
authenticator is unavailable. An authenticated administrator can regenerate
codes using a password and a valid authenticator or unused recovery code; this
invalidates prior codes, remembered credentials and other sessions. If all
factors are lost, no self-service reset or email bypass exists: recovery requires
a separately approved, identity-verified operational procedure that has not
yet been defined. Do not disable the MFA gate to recover an account.

Production requires enrollment before protected admin access. Email verification,
enrollment and logout are allowed during setup. Other existing account, role,
review and production gates remain in force; the production review gate and
verified-email prerequisite must permit a legitimate administrator to reach the
security page. Before release, back up the database, apply the MFA migration,
verify enrollment and recovery with each authorized administrator in a safe
environment, verify the production review prerequisites, establish an audited
owner-approved lost-factor procedure, and only then deploy. Production enforcement
cannot be disabled through the optional local setting. The local opt-in
IDENTITY_ADMIN_MFA_REQUIRED is false by default; it can be enabled for staging
after successful enrollment. No default secrets or recovery codes are created.

Administrator email changes require the current password and, if enrolled, an
unused MFA code. The requested address is encrypted separately and the existing
verified address remains active. A random token is stored as a SHA-256 hash and
sent to the new address in the URL fragment; the authenticated confirmation page
submits it in the request body. It expires after 30 minutes, is single-use and
is replaced on resend. Confirmation is restricted to the same administrator,
rechecks uniqueness and invalidates other database sessions and remember tokens.
The previous address receives queued request and completion notices. Sending requires
the existing SMTP transport and a correct APP_URL; production requires HTTPS.
Email delivery failures are reported, but delivery of real mail has not been
verified. Users must sign in to the requesting account before reopening the
link if it was opened while signed out. The local pending-change migration was
applied after an integrity-checked SQLite backup at
storage/app/private/admin-email-pre-migration-20261218.sqlite.

Administrator photos are separately stored as encrypted JPEG files on the
private local disk. Only the owning authorized administrator can retrieve their
photo through the no-store admin endpoint. Uploads are limited to 2 MB and
JPEG, PNG or WebP; the shared image preparer validates and decodes content,
corrects orientation and strips metadata before a proportional resize to at
most 400 pixels. Replacements are written before the database reference is
updated; old files are removed after commit and failed cleanup is queued for
the existing private-file cleanup worker. The local admin_photos migration was
applied after an integrity-checked SQLite backup at
storage/app/private/admin-photo-pre-migration-20261218.sqlite. Other deployments
must apply the migration and run the existing cleanup worker. Browser and
assistive-technology acceptance remain outstanding.

Administrator security notifications use Laravel database-format records and
the existing SMTP transport for supported account events. The administrator
bell and notification page display scoped records and allow marking them read.
Preferences can disable optional photo-activity email; mandatory security
notifications cannot be disabled through preferences. Additional categories
require supporting workflows. Delivery status and integration requirements
are documented in docs/ADMIN_SECURITY_NOTIFICATIONS.md. Admin remains English
only; Urdu and RTL are deferred.

Administrator dashboard preferences persist the sidebar state, timezone,
date/time format and supported table page size. The sidebar toggle saves to the
current administrator's account; reset restores the display defaults without
changing notification preferences. Date/time formatting is applied to the
existing administrator overview, account, member, review and notification views.
Photo review uses a separate grid size. Activity history is read-only and groups
recorded actions into security, account and administration categories. Existing
audit rows do not store general outcomes or complete login history, so the view
does not infer them. Notification Center supports all/unread and security/activity
filters, counts and owner-scoped read/unread actions.

## Phase handoff (2026-12-19)

The approved, reduced admin foundation development scope is implemented;
owner acceptance and production readiness remain pending. See
`docs/ADMIN_FOUNDATION_HANDOFF.md` for the review boundaries, consolidated
acceptance checklist, deployment prerequisites and deferred work. Historical
audit events and outcomes cannot be reconstructed from missing records.
