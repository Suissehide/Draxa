# Draxa – CEPTA web app

Web application used by CEPTA to manage its therapeutic patient education (ETP) programme: patients, appointments, weekly slots, healthcare staff, educational diagnoses, to-dos and statistics.

## Stack

- PHP 8.3, Symfony 7.4, Twig, Doctrine ORM 3
- MySQL 8.4
- Apache (`php:8.3-apache` image), everything runs in Docker

## Project layout

| Path | Contents |
|---|---|
| `src/Controller` | Pages and AJAX endpoints (patients, appointments, slots, weeks, staff, statistics…) |
| `src/Entity`, `src/Repository` | Doctrine entities: `Patient`, `RendezVous`, `Slot`, `Semaine`, `Soignant`, `DiagnosticEducatif`, `Todo`, `AppUser` |
| `src/Form` | Symfony forms |
| `src/Service/EtepeaNotifier.php` | Temporary bridge that pushes each new appointment to the legacy Etepea app |
| `templates/` | Twig views |
| `public/` | Web root and front-end assets (JS, CSS) |
| `tests/` | PHPUnit tests |
| `deploy/` | Dockerfile, entrypoint, local compose file, Dokploy compose files |

## Running locally

**Prerequisite:** Docker. PHP and MySQL don't need to be installed on the machine.

### 1. Configure the database

Create a `.env.local` file at the project root. Git ignores it and the Docker image excludes it. Put the database URL in it:

```
DATABASE_URL="mysql://root:<MYSQL_ROOT_PASSWORD>@draxa-mysql:3306/inf?serverVersion=8.4"
```

The values in `.env.local` override the ones in `deploy/.env`. Don't put local secrets in `deploy/.env`: it's committed.

### 2. Build and start

```bash
cd deploy
docker compose --env-file .env --env-file ../.env.local up -d --build --no-deps app
```

- `--no-deps` reuses the existing `draxa-mysql` container (database `inf`) instead of creating a new one.
- On startup, the entrypoint clears the cache, installs assets and runs Doctrine migrations.

### 3. Open the app

http://cepta.localhost (or http://localhost)

If `cepta.localhost` doesn't resolve (Safari, for example), add this line to `/etc/hosts`:

```
127.0.0.1 cepta.localhost
```

### Day-to-day

The source code is copied into the image at build time, so there's no live reload: run the command from step 2 again after each change.

```bash
docker logs -f draxa                                   # application logs
docker exec -it draxa php bin/console <command>        # Symfony console
docker exec draxa php bin/console dbal:run-sql "SELECT COUNT(*) FROM patient"   # check the DB connection
```

## Tests

The Docker image ships without `tests/` or dev dependencies, so tests run on the host with PHP 8.3 and Composer:

```bash
composer install
DATABASE_URL='mysql://root:root@127.0.0.1:3306/draxa_test?serverVersion=8.4' vendor/bin/phpunit
```

`SmokeTest` **drops and recreates** its database: `DATABASE_URL` must point to a database whose name ends in `_test`.

## Environment variables

| Variable | Purpose |
|---|---|
| `DATABASE_URL` | MySQL connection string |
| `APP_SECRET` | Symfony secret |
| `MAILER_URL` | Outgoing mail transport |

## Deployment

Deployment runs on [Dokploy](https://dokploy.com) using `deploy/dokploy/docker-compose.dokploy.yml` (app + its own MySQL database).
