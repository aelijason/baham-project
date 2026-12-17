# Local Laravel foundation

**Owner decision, 12 December 2026:** The current development policy is in [OWNER_DEVELOPMENT_POLICY.md](OWNER_DEVELOPMENT_POLICY.md). Historical synthetic-only manual development requirements are superseded; existing code restrictions remain until safely changed and verified. Security, consent, preservation of real data, and production release safeguards remain required.

Day 01 Task 2 uses Laravel 13 and a project-local PHP 8.4 runtime. Existing XAMPP installations and the machine PATH are unchanged. Run commands from the project root in PowerShell. Image-preparation tests require the project-local PHP GD and fileinfo extensions; CI also installs them. Enabling an extension is not evidence of hosting support.

## Start the application

```powershell
.\scripts\php.cmd artisan serve --host=127.0.0.1 --port=8000
```

Open http://127.0.0.1:8000. Day 02 Task 1 provides the custom public homepage, how-it-works, membership, personal matchmaking, about, FAQ, contact, safety, privacy/terms, agent and account availability pages. `/up` remains the health endpoint. `/member`, `/agent` and `/admin` are empty workspaces protected by their exact roles; guests receive 403. Day 02 Task 2 replaces `/login` and `/register` with synthetic local account forms and adds email verification, logout and password reset. Unverified members must confirm email before opening their workspace. Final branding/commercial/legal details remain subject to owner approval. See [architecture](ARCHITECTURE.md).

Use the wrappers: bare `php` and `composer` still use the old XAMPP runtime. `scripts/composer.cmd` uses the inspected Composer PHAR at `C:\composer\composer.phar`; adjust that path if Composer moves.

## Try the synthetic account flow

The obsolete local test-administrator creation command has been removed. Use existing authorized administrator accounts for the normal application.

Set `IDENTITY_PREVIEW_ENABLED=true` only in the ignored local `.env`, keep `APP_ENV=local` and `MAIL_MAILER=log`, then clear configuration cache. The checked-in `.env.example` defaults the flag off; PHPUnit enables it only for tests. Account routes refuse production environments or external mailers even if the flag is true.

Open `/register` and use an invented `@example.test` address, synthetic name/date of birth, a password of at least 12 characters (maximum 72 UTF-8 bytes), and both declaration checkboxes. The date must be on or before the 18th-birthday boundary in Asia/Karachi. Do not enter real personal details. This is a preview acknowledgement, not acceptance of unapproved final legal terms.

Verification and recovery email goes to the protected, ignored `storage/logs/laravel.log`; no email is delivered externally. Open that local file privately to use your own verification or reset URL. Never paste mail logs, tokens or application keys into chat or commit them. Email links expire; reset links are single-use. `/forgot-password` requests recovery. Logout uses a POST form; no logout GET action exists.

Use the English/اردو switch in navigation (inside Menu on narrow screens). Account forms, validation and notifications support Urdu/RTL. Full public-page/footer translation is still pending and remaining English content is marked accordingly. Verification only confirms email; the member workspace remains an empty shell and private ID/photo collection is closed.

Security defaults: login 5 attempts per account/IP per minute plus an IP cap of 20; registration 5/minute/IP; recovery 5/minute/IP plus the framework's reset-token generation throttle; verification/resend 6/minute. These are local implementation defaults, not provider limits or commercial promises.

## Verification commands

```powershell
.\scripts\composer.cmd validate --strict
.\scripts\php.cmd vendor/laravel/pint/builds/pint --test
npm.cmd ci
npm.cmd run build
.\scripts\composer.cmd test
.\scripts\composer.cmd audit
```

The GitHub Actions workflow defines these checks on PHP 8.4 and Node 24. Remote CI remains unverified until the repository is pushed with owner approval. Preserve both dependency lockfiles.

## Local and test environments

The ignored `.env` uses SQLite, encrypted database sessions, database cache/queues, log mail, and debug off. The generated application key remains only in `.env`. PHPUnit uses an in-memory database and isolated array sessions/cache/mail. An explicit integration test exercises a real database queue worker in memory.

```powershell
.\scripts\php.cmd artisan migrate
.\scripts\php.cmd artisan db:seed
.\scripts\php.cmd artisan queue:work database --stop-when-empty --max-time=50 --tries=1
```

Use these commands only against the local synthetic SQLite environment. The seed creates three explicitly synthetic, unverified users with `example.test` addresses and random non-disclosed passwords, is repeatable, and refuses environments other than local/testing. Seed passwords remain random and undisclosed; create your own synthetic preview account rather than expecting fixed demo credentials.

MySQL remains the intended deployment database. Its connection configuration is available, but no credentials are assumed. MySQL integration/concurrency tests require a dedicated synthetic database later.

## Safety and installation notes

The root `.htaccess` denies access through XAMPP's `htdocs` mapping. Use Artisan's local server or a virtual host rooted at `public/`. Never serve the repository root. The private local filesystem disk has automatic signed serving disabled; future downloads require explicit authorization. No public storage link was created.

Git ignores `.env`, SQLite databases, runtime downloads, dependencies, logs, caches and setup staging. Existing `logo/` and `reference/` directories remain on disk and are excluded from Git pending licensing/privacy review. No commit or push is performed by setup.

PHP 8.4.28 NTS VS17 x64 was downloaded from the official PHP distribution and verified against SHA-256 `c1f9280588b7b6ad7b518969022f0b0175f106fab9d0639ad0e4ce7cd47ac1ed`. See [PHP downloads](https://www.php.net/downloads.php?os=windows&version=8.4).

To reconstruct the Windows runtime, verify and extract the official archive to `.tools/php84`, copy `php.ini-development` to `php.ini`, set `extension_dir` to the runtime's `ext` directory, and enable curl, fileinfo, mbstring, openssl, pdo_mysql, pdo_sqlite, sqlite3 and zip. CI provisions PHP independently.

For a fresh dependency install, run `scripts/composer.cmd install`, copy `.env.example` to `.env` only if absent, generate an application key, create `database/database.sqlite` only if absent, run the local migrations, and run `npm.cmd ci` followed by `npm.cmd run build` before serving or testing Blade pages. Never overwrite an existing environment or database. In-memory tests do not need the disk database.

No deployment, production database, real identity collection or live charging is configured. Hosting checks remain deferred at the owner's request.
