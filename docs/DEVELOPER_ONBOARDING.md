# Baham developer onboarding

The Docker setup was checked on the owner's Windows machine with two isolated local copies. Use synthetic accounts and data only. Never place existing member data or production secrets in the checkout, volumes, images, logs, or repository.

## Prerequisites and safety

Use your own GitHub account with two-factor authentication and access to the private Baham repository. Install Git, Docker Desktop with Compose, and an editor. Docker Desktop has licensing and system requirements; on Windows, use a supported WSL 2 installation. Review `AGENTS.md`, `docs/OWNER_DEVELOPMENT_POLICY.md`, and `docs/PROGRESS.md`. Existing normal-account and prototype gates remain in effect.

Clone to a **new directory**. Do not use the owner's existing checkout. The container refuses a checkout with an `.env` or local SQLite database. The source tree is mounted into the container, so a clean clone is essential: do not put backups, other databases, private photographs or documents in that tree. Runtime storage, dependencies, the SQLite database and the generated key live in separate Compose volumes, scoped to the Compose project name. Use a unique project name per checkout and never reuse another environment's name.

## Start a clean local environment

In a terminal in the clean clone, choose a unique project name and available ports. Example PowerShell:

```powershell
$env:COMPOSE_PROJECT_NAME = 'baham-dev-yourname'
$env:BAHAM_APP_PORT = '18000'
$env:BAHAM_VITE_PORT = '15173'
$env:BAHAM_MAIL_PORT = '18025'
docker compose build
docker compose run --rm app setup
docker compose up -d
```

Open `http://127.0.0.1:18000`; local test mail is captured at `http://127.0.0.1:18025`. Use only addresses and accounts you are authorized to create for local testing. Mailpit captures SMTP by default; do not configure SMTP relaying or external mail providers in this environment. Its web UI is bound to localhost and is for synthetic messages only.

After registering, open Mailpit and read the Baham verification message to get the six-digit OTP. If delivery previously failed, use Resend code on the verification page after the mail configuration is fixed.

The setup command creates a random key only if this project's dedicated state volume has none, installs dependencies, creates an isolated SQLite database if absent, runs non-destructive pending migrations there, and builds assets. It never seeds accounts. Avoid simultaneous first setup for the same project name. If a setup or build fails, investigate rather than deleting volumes. The Docker entrypoint intentionally uses the container's PHP 8.4 binary; the `scripts/php.cmd` requirement remains in force for PHP commands on the existing Windows host. This distinction needs owner review because AGENTS.md currently describes the Windows wrapper without a container exception.

The `queue` service runs `php artisan queue:work database` so queued emails (payment alerts and decisions) are sent to Mailpit; start it with `docker compose up -d queue` or `docker compose up -d app queue mailpit`. The separate Vite service exposes only localhost. `public/hot` and development build artifacts belong to the clean checkout. If hot reload is not needed, start `app` and `mailpit` rather than `vite`; test the production build with `docker compose run --rm app npm run build`.

## Checks and stopping

```powershell
docker compose run --rm app test
docker compose run --rm app vendor/bin/pint --test
docker compose run --rm app npm run build
docker compose stop
```

The test command clears development database and mail environment variables. `tests/bootstrap.php` also enforces an isolated test key, in-memory SQLite and array mail before application bootstrap, even if the invoking shell supplies different database settings. The committed `.env.testing` contains only a non-secret comment; the entrypoint refuses a modified or private test environment file. Do not override test settings to point at a real database. `stop` preserves containers and volumes. Do not use `docker compose down --volumes`, `docker volume prune`, or delete the project volumes. Store backups of synthetic data and its matching key securely if needed; the volume `dev-state` contains both the SQLite database and encryption key, and `dev-storage` contains uploads. Stop writes before creating a backup and test restoration separately. Do not distribute the key or backups in Git.

## Work on a task

Update your local `main`, create a branch for the task, and push that branch only:

```powershell
git switch main
git pull --ff-only origin main
git switch -c feature/short-task-name
git add <reviewed-files>
git commit -m 'Describe the change'
git push -u origin feature/short-task-name
```

Open a pull request into `main`, explain the behavior and tests, and ask for review. Do not directly push to `main`, force-push another person's branch, include data or credentials, or merge without the required review. If a conflict occurs, coordinate with the other developer, update your own branch, resolve carefully, rerun relevant checks, and request review again.
