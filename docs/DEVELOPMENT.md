# Development guide

This document describes the local development environment and the commands used to work on this project.

## 1. Requirements

- Git.
- Docker Desktop with WSL2 integration enabled for the Linux distribution used by the project.
- WSL2 terminal.
- Gitleaks installed in WSL for the pre-commit secret scan.

PHP, Composer, PHPUnit, PHP_CodeSniffer and PHPStan are provided by the Docker app container. They do not need to be installed separately in WSL.

## 2. Initial setup

Clone the repository and enter its directory.

Create the local environment file:

```bash
cp .env.example .env
```

Edit `.env` and replace placeholder values with your own local configuration and credentials.

Important:
- Never commit `.env`.
- Never copy real credentials into `.env.example`, source code, tests, logs or documentation.
- Do not share the contents of `.env`.
- `.env.example` contains variable names and safe placeholders only.

## 3. Build and start the environment

Build the app image and start the services:

```bash
docker compose up -d --build
```

Install PHP dependencies inside the running app container:

```bash
docker compose exec app composer install
```

Check service status:

```bash
docker compose ps
```

Follow the app logs:

```bash
docker compose logs -f app
```

The app is published on `http://localhost:8088` by default. Change the port with `APP_PORT` in `.env`.

MySQL is available to the app through the Compose service hostname `db` and internal port `3306`. The host port is controlled by `DB_HOST_PORT`.

## 4. Everyday Docker commands

Start services:

```bash
docker compose up -d
```

Stop services without deleting containers or database data:

```bash
docker compose stop
```

Restart services:

```bash
docker compose restart
```

Rebuild the app image:

```bash
docker compose build app
```

Recreate only the app container after rebuilding:

```bash
docker compose up -d --force-recreate app
```

Open a shell in the app container:

```bash
docker compose exec app sh
```

The database uses the named volume `db-data`. Do not use `docker compose down -v` unless you intentionally want to delete the persisted database volume and its data.

## 5. Composer and quality checks

Run Composer commands inside the app container:

```bash
docker compose exec app composer install
```

Run the PHPUnit test suite:

```bash
docker compose exec app composer test
```

Run the coding-standard and static-analysis checks:

```bash
docker compose exec app composer check
```

Run PHPCS directly:

```bash
docker compose exec app composer lint
```

Automatically fix supported coding-standard violations:

```bash
docker compose exec app composer lint:fix
```

Run PHPStan directly:

```bash
docker compose exec app composer analyse
```

The Composer scripts are defined in `composer.json`. The project uses PHPUnit for tests, PHP_CodeSniffer for PSR-12 style checks and PHPStan at level 6 for static analysis.

## Database migrations

With the services running, apply the SQL files in `migrations/` to the database
configured by `DB_DATABASE`:

```bash
docker compose exec app php bin/migrate.php
```

Files are applied in filename order. Completed filenames are recorded in
`schema_migrations` and skipped on subsequent runs. The runner takes a MySQL
lock for the selected database; if another runner holds it, wait for that run
to finish and retry. The lock does not stop manual database changes.

MySQL schema statements can take effect before a later statement fails. If a
migration fails, do not immediately retry: inspect the named file and the
database state first. Determine whether partial changes need manual repair or a
restore before retrying. Do not mark a migration as completed without verifying
that all of its intended changes were applied. Never print credentials while
diagnosing a failure.

## 6. Pre-commit hook

The repository includes a versioned hook in `.githooks/pre-commit`.

Enable it for the local clone:

```bash
git config core.hooksPath .githooks
```

The hook performs these checks:

1. Gitleaks scans staged changes from WSL.
2. If staged PHP files are present, PHPCS checks those files inside the Docker app container.
3. PHPStan analyses the project inside the Docker app container.

The app container must be running and Composer dependencies must be installed before committing staged PHP changes. Gitleaks must be installed and available in WSL.

Run the hook manually:

```bash
git hook run pre-commit
```

If the hook reports that the app container is unavailable, start the environment with `docker compose up -d`. If PHP dependencies are missing, run `docker compose exec app composer install`.

Do not bypass the hook to commit code with failed checks. Investigate and fix the reported issue first.

## 7. Git workflow

Stage only the files related to the change. Avoid staging the entire working tree when unrelated or local files may be present.

Review the staged changes before committing:

```bash
git status --short
```

```bash
git diff --cached
```

Use small commits that represent one logical change. Commit messages follow Conventional Commits, for example:

```text
feat: add webhook verification
test: cover invalid webhook tokens
fix: reject invalid request methods
docs: document local development workflow
chore: update Docker build exclusions
```

Review every changed line, including AI-generated changes, before committing.

## 8. Secrets and build context

The repository uses `.gitignore` to prevent local and sensitive files from being committed. `.dockerignore` excludes files that should not be sent to the Docker build context, including local environment files, Git metadata, local skills, dependencies and development caches.

These mechanisms serve different purposes:

- `.gitignore` controls which untracked files Git normally shows and stages.
- `.dockerignore` controls which files are sent to Docker when building an image.
- `env_file: .env` in Compose supplies runtime environment variables to the app container. It does not require copying `.env` into the image.

Never add credentials to the Dockerfile or bake secrets into an image. Keep real credentials in the local `.env` file.

## 9. Project notes and assistant skills

Project planning and requirements are maintained in:

- `docs/ROADMAP.md`: milestones, work board and implementation sequence.
- `docs/SPEC.md` functional and non-functional requirements.

Reference skills used during AI-assisted development are kept under `.claude/skills/`. They are project reference material and are separate from the runtime application.

## 10. Current project status

This guide documents the development environment, not the completion status of product features. Check `docs/ROADMAP.md` and `docs/SPEC.md` for the current implementation status and outstanding requirements.
