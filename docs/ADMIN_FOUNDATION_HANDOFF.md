# Administrator foundation handoff

Status on 19 December 2026: the approved reduced development scope for admin
account settings and security, global search, the notification bell and
Notification Center is implemented. Owner browser acceptance and production
readiness remain pending. The administrator interface remains English-only.
This handoff does not authorize implementation of deferred modules.

## Commit review boundary

On 21 December 2026 the isolated feature checkout was based on GitHub `main`
at `e5671ad`, which already includes the reviewed dependency security update,
GD WebP support and both member-search test corrections from PR #1. The admin
changes were copied selectively onto that base, preserving the original working
tree. The unrelated local collaboration progress entry is excluded. The following
paragraphs record the earlier 19 December handoff context.

The isolated checkout installed the exact Composer and npm lockfiles and passed
542 PHP tests / 6,988 assertions, four JavaScript tests, Pint, JavaScript syntax,
Composer strict validation and audit (no advisories), the Vite build and admin
route listing. The build reported runtime-resolution warnings for the tracked
hero image and three identity-verification public images. The files exist in
the checkout; target-host availability remains a production acceptance item.

The current `feature/admin-account-settings` branch points to the same commit as
local `main`; the implementation is in the working tree, with no staged changes
at handoff. Review the full diff and untracked admin files together: identity
controllers, middleware, jobs, models, notifications, search providers and
support code; the eight admin migrations; admin Blade views and feature tests;
and the shared routes, user model, layout, header, navigation, CSS, JavaScript,
translations and security documentation on which they depend. Shared files can
also contain earlier work: inspect and stage their individual hunks, not the
entire working tree. Include this handoff and the three admin implementation
documents and progress update after review.

The working tree already contains changes outside this phase, including member
Search Profiles and synthetic-preview test adjustments and `composer.lock`
churn. Do not silently include these in the admin commit. The existing Dockerfile
change adds GD WebP support, which can be relevant to administrator photo uploads;
review whether the deployment image requires it and include it deliberately if
so. Preserve all unrelated work. Review the complete staged diff and its file
list before committing; avoid `git add .`. Nothing was staged by this handoff.

The unstaged lockfile also changes versions of Laravel, Guzzle and several
Symfony packages. Tests in this workspace run against the installed dependencies,
not a verified clean checkout of the eventual commit. Review those version changes
separately and repeat installation and tests against the exact proposed commit
and lockfile before treating the PR as verified.

The tracked `.env.example`, `.env.hosting.example` and `.env.testing` are
pre-existing templates, not new admin changes. `.env`, local SQLite databases,
private storage backups and administrator photos are ignored. A filename scan of
the changed and untracked set and a limited high-confidence secret-pattern scan
found no private database, uploaded image or obvious credential material. This
is not a guarantee: inspect the final staged diff and commit history for secrets,
personal data, backups and photographs before sharing. Never force-add ignored
private files.

Route registration and local migration status were checked; the eight admin
migrations are applied locally and no duplicate migration filenames were found.
This does not establish compatibility with another database or resolve migration
ordering conflicts in other branches. The legacy member search endpoint remains
for compatibility; admin page shortcuts do not have a duplicate results page.
Prototype routes retain their separate gates. Security review is bounded by the
available code and automated checks; an independent production review remains.

On this workspace, PHP 8.4.28 via `scripts/php.cmd` ran the full
`scripts/php.cmd artisan test --compact` suite: 542 tests and 6,988 assertions
passed. `scripts/php.cmd vendor/bin/pint --test`, `node --check
resources/js/app.js`, `npm.cmd run build`, admin route listing and migration
status checks passed. Vite retained the existing hero image warning. No new
browser acceptance or real SMTP delivery was performed for this handoff.

## Owner manual acceptance

Use authorized test accounts and test mailboxes in an isolated environment.
Keep the existing administrator's access and recovery codes safe; do not enable
production MFA enforcement until the rollout prerequisites below are met.

- Sign in and verify role boundaries, protected admin URLs, logout, remembered
  sessions and that normal member login and navigation remain unaffected.
- Review Personal Information, password-confirmed changes and phone handling.
  Request, resend, cancel and verify an email change; check expiry, old-address
  notices, existing-address retention until verification and other-session logout.
- Upload, preview, replace and remove JPEG, PNG and WebP photos; check invalid
  and oversized uploads, initials fallback, header and dropdown, and isolation
  from other accounts. Do not use private photos in test fixtures or commits.
- Enroll MFA with QR and manual key, confirm it, sign in and test invalid and
  expired codes, one-use recovery and regeneration. Verify protected URLs and
  stale remembered sessions cannot bypass MFA.
- Check database-backed active sessions and revocation, personal activity
  filters, supported display preferences, sidebar persistence and reset. Only
  actual recorded events and outcomes should be displayed.
- Search supported pages, members and review records, including exact IDs and
  authorized names/email; check permissions, pagination, direct destinations,
  empty/error states, keyboard shortcuts, focus and dismissal.
- Check bell and Notification Center ownership, unread/category filters,
  mark-read/unread, mandatory versus optional preferences, and queued delivery
  status. Exercise a known safe failure and authorized retry in isolation.
- Review desktop, tablet and mobile layouts, keyboard and screen-reader access,
  and another browser. The prior isolated search smoke does not replace this
  acceptance. Verify actual email delivery and notices only with approved SMTP.

## Production prerequisites and deferred work

- Independently review authorization, MFA/session handling, privacy, queue
  behavior and staged changes; test on the target PHP, database and hosting.
- Back up and restore-test the database and private files, review migrations and
  deployment sequencing, and confirm GD supports the advertised image formats.
- Establish and approve an audited lost-all-factors recovery procedure; verify
  administrator enrollment, recovery and existing production review/email gates
  before enforcing MFA. Do not disable security gates to recover access.
- Configure HTTPS, APP_URL and approved SMTP; verify email-change and security
  mail end to end. Run and monitor the `admin-security` database queue worker,
  scheduler, failed/uncertain deliveries and private-file cleanup. Transport
  acceptance is not proof of inbox delivery; investigate uncertain SMTP outcomes
  before any retry. See `ADMIN_SECURITY_NOTIFICATIONS.md`.
- Verify session management against the chosen database-backed session setup,
  search performance on the target database, deployment assets and the existing
  `hero.webp` Vite runtime-resolution warning. The referenced image is tracked;
  runtime availability has not been verified on the target host.
- Admin Urdu/RTL, richer audit outcomes and historical login events, additional
  search providers, security event categories and unfinished business modules
  remain deferred. Do not fabricate historical audit records or represent
  prototype workflows as production capabilities.

## Suggested commit and pull request

Commit message: `feat(admin): establish account security and global header`

PR title: `Implement administrator account security and global header`

PR description:

> Adds administrator account settings, TOTP and recovery, verified email
> changes, private profile photographs, permission-scoped global search, and
> owner-scoped security notifications with queued delivery. Retains existing
> member authentication and authorization gates. Eight admin migrations require
> a reviewed deployment. Automated checks and outstanding owner acceptance,
> SMTP, queue operations and production MFA recovery must be documented in the
> final PR after the staged diff is reviewed. See this handoff for details.
