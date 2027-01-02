# Open Admin (open-admin)

![Xiao An — open-admin project pet](../../public/img/pet.svg)

A full-stack admin dashboard built on **webman v2 + Flutter**: authentication and RBAC permissions, 18 layers of defense in depth, Prometheus observability, and multi-platform clients (Flutter Web / HarmonyOS).

> The project pet "**Xiao An**" is a shield-shaped guard robot, standing guard at the "protection" and "authentication" checkpoints of the middleware chain.
> Asset [`public/img/pet.svg`](../../public/img/pet.svg): pure SVG (no scripts, no external dependencies, supports dark backgrounds and `prefers-reduced-motion`), also used as the site icon.
>
> Design diagrams: [System Architecture](../../docs/diagrams/architecture.svg) · [Feature Design](../../docs/diagrams/features.svg) · [Lifecycle](../../docs/diagrams/lifecycle.svg)

> [中文](../../README.md) | [Open Source vs Commercial](../EDITIONS.en.md) | [Architecture Diagrams](../ARCHITECTURE.en.md) | [Design Doc](../DESIGN.en.md) | [Security](../SECURITY.en.md) | [API Reference](../API.en.md)

## Features

| Domain | Feature | Notes |
|--------|---------|-------|
| 🔐 Auth | Login/Refresh/Logout | Click captcha (marker consumed atomically) + JWT + blacklist; placeholder bcrypt for unknown users when the password length is valid; 60s refresh-rotation grace + rotation lock (409) + HarmonyOS single-flight |
| | Account lockout | 5 failures → 15 min lock (existing users by userId, unknown usernames by normalized name) |
| | Concurrent session limit | Max 3 active tokens per user; password change/disable/delete revokes all sessions |
| 📊 Dashboard | Real-time stats/trends/distribution/logs | Redis cached 5 min |
| 👥 Users | CRUD + batch delete/toggle status + role assignment | Soft delete + password confirmation (5 failures / 5 minutes throttled); cannot delete yourself or the last enabled super admin; role grants limited to the actor's permission subset and management boundary |
| | Excel batch import (async) | 202 + `job_id`; a single `import-worker` consumes the queue serially and `GET /admin/import/status/{job}` polls progress; row-level validation + generic error report; 5MB / 2,000 rows / 32,000 cells pre-checked; Redis import lock (HTTP 409 when busy, fail-closed when Redis is down) |
| 🔒 Roles & Perms | Role CRUD + permission tree + role assignment | RBAC method.path granularity; `GET /admin/role/options` returns only assignable enabled roles; role create/update/delete are also bounded by the permission-subset rule (`RbacService::canGrantPermissions`), the role list returns selected permissions, permission slugs containing `*` are rejected and `*` rows in ordinary roles are ignored; built-in `super_admin` cannot be edited/deleted (wildcard `*` permission) |
| ⚙ Config | Key-value CRUD | Grouped management |
| 📋 Audit | Log query + source detection | 8 platforms auto-detected; phone/email/id_card/mobile/address masked recursively in request bodies; bodies over 60KB are truncated on UTF-8 boundaries so TEXT writes never drop audit rows |
| 📁 Files | Upload/Excel export/PDF export | Sensitive data auto-masked; data cells written as explicit strings (formula-injection protection); exports over 5,000 rows, unknown tables/filter fields or non-scalar data return 422; invalid hashids and malformed inputs return 422 instead of 500 |
| 🛡 Security | 18-layer defense-in-depth | XSS/SQLi/path traversal/cmd injection/CSRF/rate limit/CSP (including per-location CSP for the static site); the security middleware passes Content-Type/length/Host/Origin explicitly (resident processes have no $_SERVER request values); captcha limited to 30/min per IP with the package's global-quota limiter disabled; password change and confirmation share a 5-per-5-minute throttle; install wizard only registered without `install.lock`; API/admin fail closed with 503 when Redis is down |
| 🏥 Ops | Health check/metrics/API docs/security.txt | `/health` returns 503 when the database or Redis is unavailable; Prometheus gauges `open_admin_active_users` / `open_admin_total_users` / `open_admin_db_up` / `open_admin_redis_up` / `open_admin_info` (version from `config/app.php`, overridable via `APP_VERSION`) + OpenAPI 3.0 + lightweight `/apidoc/` debug UI + Docker CI |
| 🌐 i18n | Chinese/English | Accept-Language header / ?lang= param |

## Project Pet · Xiao An

![Xiao An](../../public/img/pet.svg)

**Xiao An** (小安) is the open-admin project pet, named after 「**安**全」 (security) and 「管理后**台**」 (admin dashboard) — a shield-shaped guard robot.

- **Shield-shaped body** — stands for the 18 layers of defense in depth; the antenna on top stays lit, standing for a service that lives in memory (webman/workerman)
- **Two eyes on the face screen** — they blink on a timer; they watch every request, and they watch the middleware chain
- **Verification badge on the chest** — the checkmark stays lit, standing for a passing `method.path` permission check

**Where it appears**

| Location | Form |
|------|------|
| Site home page `GET /` | Main mascot + project intro and entry navigation ([`app/view/index/view.html`](../../app/view/index/view.html)) |
| Install wizard `/install` | Header mascot of the three-step wizard (`InstallController::layout()`) |
| Browser tab | Site icon `rel="icon" type="image/svg+xml"` |
| This document and the design diagrams | Project avatar + the pet card in the bottom-right corner of the architecture diagram |

> Single source of the asset: [`public/img/pet.svg`](../../public/img/pet.svg). Editing it updates every location above at once.

**Want to draw your own?** Icon spec: primary `#1677FF`, warm antenna `#FA8C16`, verification green `#52C41A`; canvas `240 × 320`, shield centered, minimum usable size 48 px.

## Copyright

```
Copyright (c) 2026 erik, erik@erik.xyz, https://erik.xyz
```

This copyright notice is permanent, must not be modified, removed, or reversed. All project files are protected under this copyright.

## Tech Stack

| Layer | Technology | Notes |
|---|------|------|
| Backend | webman v2 (workerman) | High-performance PHP daemon framework |
| PHP | 8.0–8.6 | 8.0 uses webman 1.6 compatibility line, 8.1+ uses webman 2.x |
| Database | MySQL 8.0+ | Table prefix `erik_`, BIGINT non-auto-increment PKs |
| Admin Frontend | Flutter 3.x | Web renders as desktop admin panel (`apps/flutter/`) |
| Mobile | HarmonyOS ArkTS | Native HarmonyOS client (`apps/harmonyos/`), supports phone/tablet/2in1 |

## Core Packages

| Package | Purpose |
|---|------|
| `erikwang2013/snowflake-php` | Globally unique BIGINT primary key generation |
| `erikwang2013/hashids` | API-layer ID encryption to hide real database IDs |
| `erikwang2013/jwt-webman` | JWT token issuance and verification |
| `erikwang2013/encryption` | Transport-layer sensitive data encryption |
| `erikwang2013/encryptable` | Database-layer sensitive field auto encryption |
| `erikwang2013/season` | Country flag data |
| `erikwang2013/poster-php` | Click captcha generation/verification + poster generation |
| `phpoffice/phpspreadsheet` | Excel export (resolves compatible 2–5 per PHP version) |
| `dompdf/dompdf` | PDF export (^3.1.6, includes security advisory fixes) |
| `illuminate/database` etc. | ORM / validation / translation (Laravel 9–11; PHP 8.0–8.2 resolve compatible versions automatically) |

## Project Structure

```
open-admin/
├── app/
│   ├── admin/controller/       # Admin controllers
│   │   ├── DashboardController.php # Dashboard (Redis cached)
│   │   ├── UserController.php      # User CRUD + batch ops
│   │   ├── RoleController.php      # Role CRUD
│   │   ├── PermissionController.php# Permission CRUD
│   │   ├── ConfigController.php    # System config CRUD
│   │   ├── LogController.php       # Operation log viewer
│   │   ├── ProfileController.php   # Profile + logout
│   │   ├── ExportController.php    # Excel/PDF export
│   │   ├── ImportController.php    # Excel import users (async enqueue/status)
│   │   ├── UploadController.php    # File upload
│   │   ├── HealthController.php    # Health check
│   │   └── DocsController.php      # OpenAPI docs
│   ├── api/
│   │   └── v1/controller/          # API v1 controllers (version reflected in the /api/v1 URL prefix)
│   │       ├── CaptchaController.php
│   │       └── AuthController.php    # Login/Refresh
│   ├── common/                 # Common utilities
│   │   ├── HashidsService.php
│   │   ├── SnowflakeService.php
│   │   ├── EncryptionService.php
│   │   ├── SessionService.php  # Session revocation + permission-cache clearing
│   │   ├── RbacService.php     # RBAC authorization boundaries (roles/permissions/target-user)
│   │   ├── JwtService.php      # Shared JWT instance
│   │   ├── Validator.php       # Validation via illuminate/validation (Laravel 9–11)
│   │   ├── SecurityRedisStorage.php # Security-package blacklist storage (reuses support/Redis)
│   │   └── ImportJobService.php# Import lock/queue/job metadata
│   ├── middleware/             # Middleware
│   │   ├── Cors.php            # CORS
│   │   ├── SecurityFilter.php  # Attack detection (HTTP method restriction/XSS/SQLi/path traversal/cmd injection/CSRF)
│   │   ├── RateLimit.php       # Redis rate limiting
│   │   ├── AdminAuth.php       # JWT auth + blacklist + account status/password watermark (fail-closed)
│   │   ├── AdminPermission.php # RBAC authorization (versioned Redis cache, 60s)
│   │   └── OperationLog.php    # Auto operation logging (with source detection)
│   ├── model/                  # Eloquent models
│   ├── process/                # Processes (Http, Monitor, LogCleanup, ImportWorker)
│   └── view/index/view.html    # Site home page template (GET /, with the project pet and entry navigation)
├── apps/
│   ├── flutter/                # Flutter Web admin panel
│   └── harmonyos/              # HarmonyOS client (auto token refresh)
├── config/                     # Config files
├── database/install.sql        # SQL install script (incl. permission seeds)
├── docs/                       # Documentation
│   ├── diagrams/               # Diagram directory
│   │   ├── architecture.svg    # System architecture design diagram (hand-written SVG)
│   │   ├── features.svg        # Feature design diagram (hand-written SVG)
│   │   ├── lifecycle.svg       # Lifecycle diagram (hand-written SVG)
│   │   └── 01..12-*.md         # Decomposed diagrams (Mermaid, Chinese/English)
│   └── translations/           # English docs (README.en / CLAUDE.en)
├── public/                     # Public entry (Web root)
│   └── img/pet.svg             # Project pet "Xiao An" (SVG, also the site icon)
├── site/                       # Responsive static site (Chinese/English, search, install/architecture/changelog)
├── deploy/                     # Single-machine production stack (compose + secret generation + Nginx/TLS)
└── vendor/                     # Composer dependencies
```

## Architecture Design and Diagrams

All three diagrams are **pure hand-written SVG** (no scripts, no external font dependencies, infinitely scalable). View them directly on GitHub or in a browser, or drop them into slides and documents:

| Diagram | Content | File |
|---|------|------|
| System Architecture | Four-layer topology: client layer → gateway layer → webman application layer (middleware chain / controllers / common services) → storage layer, with security and observability on the right | [`docs/diagrams/architecture.svg`](../../docs/diagrams/architecture.svg) |
| Feature Design | 12 feature domains → controller entry points → key capabilities, with the middleware execution chain and data interface conventions at the bottom | [`docs/diagrams/features.svg`](../../docs/diagrams/features.svg) |
| Lifecycle | Install → startup → request intake → protection → authentication → processing → persistence → response audit, including exception branches and token lifecycle | [`docs/diagrams/lifecycle.svg`](../../docs/diagrams/lifecycle.svg) |

![open-admin system architecture design diagram](../../docs/diagrams/architecture.svg)

![open-admin feature design diagram](../../docs/diagrams/features.svg)

![open-admin lifecycle diagram](../../docs/diagrams/lifecycle.svg)

> For editable source-level diagrams, see [`docs/ARCHITECTURE.en.md`](../ARCHITECTURE.en.md) and [`docs/diagrams/`](../../docs/diagrams/) (Mermaid, can be pasted into [Mermaid Live](https://mermaid.live/) for editing).

## Requirements

- PHP >= 8.0 (8.0–8.6 supported; PHP 8.0 resolves to EOL dependencies such as webman-framework 1.6 / Laravel 9 / Symfony 6.0 and `composer.json` disables `audit.block-insecure` to allow installing them; PHP 8.2+ is recommended for production)
- Composer 2.x
- MySQL >= 8.0
- Flutter >= 3.41 (frontend development only)

## Quick Start

### 1. Install Dependencies

```bash
composer install
```

### 2. Configure Environment

```bash
cp .env.example .env
```

Key environment variables:

| Variable | Description | Default |
|---------|-------------|---------|
| `JWT_SECRET_KEY` | JWT signing key (read by `config/jwt.php`) | `open-admin-jwt-secret-change-in-production` |
| `HASHIDS_SALT` | Hashids salt | `open-admin-hashids-salt-2026` |
| `ENCRYPTION_KEY` | API encryption key | 32-byte default |
| `SNOWFLAKE_DATACENTER_ID` | Datacenter ID (0-31) | `1` |
| `SNOWFLAKE_WORKER_ID` | Worker ID (0-31) | `1` |

**Always change all keys to random strings in production.**

### 3. One-Click Install

Start the server, then open the install wizard in your browser to set up the database and create an admin account:

```bash
php start.php start
```

Default: `http://0.0.0.0:8791` (change port in `config/process.php`).

Open **`http://localhost:8791/install`** and follow the wizard:

| Step | Description |
|------|-------------|
| ① Database | Host, port, database name, username, password |
| ② Admin Account | Admin username and password you choose (there is no built-in default account) |

Click "Start Install" — tables are created, permissions seeded, admin account created, and `.env` is updated automatically.

> After installation, `runtime/install.lock` is created to prevent re-installation. Deleting that file alone is **not** enough: the installer refuses to run again when admins already exist in the database. Re-installation requires an empty (or restored, admin-free) database, then delete `runtime/install.lock`.

### 4. Login

Visit `http://localhost:8791` and log in with the admin credentials set during installation.

### 5. Start Frontend (Optional)

**Flutter admin panel (Web):**

```bash
cd apps/flutter
flutter pub get
flutter run -d chrome    # Web (desktop admin panel style)
```

**HarmonyOS client (Mobile):**

Open `apps/harmonyos/` in DevEco Studio and run on a device or emulator.

### 6. Docker Compose Quick Start (local or single-host trial)

> **⚠ Local trial only**: the database passwords and JWT/encryption keys in `.env.docker` are public, deliberately invalid placeholders. Replace them with valid values before first use, and **never expose this stack to the public internet**. For production use `deploy/` (per-service env files and generated random secrets).

The `docker-compose.yml` at the project root provides a 4-service quick-start stack: Nginx, PHP (webman app), MySQL, Redis.

```bash
# 1. Configure Docker environment variables
cp .env.docker .env

# 2. Start all services
docker compose up -d

# 3. Open the install wizard in your browser
# http://localhost/install  (fill in DB and admin info; DB host: mysql)

# 4. Access
# http://localhost  (Nginx: static site + reverse proxy to webman)
# http://localhost/api/v1/...  (API)
```

- `Dockerfile`: PHP 8.3 + OPcache + redis/zip/gd (FreeType/JPEG) + Composer, based on `php:8.3-cli-alpine` (`--build-arg PHP_VERSION=8.0` switches to 8.0–8.6)
- `docker-compose.yml`: 4 services; app listens on 8791 inside the container network only, exposed through Nginx on port 80
- `.env.docker`: Docker-specific environment variables

> For production, use the single-machine stack in `deploy/` (nginx/app/init/mysql/redis/backup with per-service env files, generated secrets and TLS); see "Deployment" below.

## Database Conventions

- **Prefix**: `erik_`
- **Primary Key**: `id BIGINT UNSIGNED NOT NULL`, **NO AUTO_INCREMENT**
- **ID Generation**: PKs are generated at the application layer via `SnowflakeService::generate()`
- **Required Columns**: Every table must have `id`, `created_at`, `updated_at`
- **Soft Delete**: Add `deleted_at DATETIME DEFAULT NULL` where needed
- **Sensitive Fields**: Phone, email, ID card — stored as ciphertext via the `encryptable` plugin, database column type `VARCHAR(500)`

## API Documentation

The complete API reference (response format, error codes, all endpoint details, auth flow, rate limiting, middleware chain) lives in **[docs/API.en.md](../API.en.md)**. Highlights:

- **Response format**: `{ "code": 0, "message": "success", "data": {...} }`, `code=0` means success
- **Error codes**: `202` async import enqueued / `400` bad request / `401` unauthenticated (including deleted/disabled account or token issued before the password-change watermark) / `403` forbidden (including role-grant and target-management boundaries) / `404` not found / `409` conflict (refresh rotation or import lock) / `422` validation failed / `429` rate limited / `500` server error / `503` Redis or database failure makes auth, rate limiting, import or session revocation fail closed
- **API versioning**: the version is reflected in the URL prefix (e.g. `/api/v1/...`), not in request headers
- **Authentication**: `Authorization: Bearer {token}`; access_token TTL 2h, refresh_token TTL 14d; rotated refresh tokens keep a 60-second grace period; password change/disable/delete revokes all sessions for that user
- **Interactive debugging**: `/apidoc/` is a single-file same-origin UI that reads the OpenAPI spec from `GET /api/docs`
- **ID handling**: IDs in requests/responses are hashid-encrypted strings, real database IDs are never exposed

## Frontend Notes

### Flutter Admin Panel (Desktop Style)

- **Layout**: Collapsible sidebar (64px/240px) + header + content area, responsive breakpoints (phone/tablet/desktop)
- **Pages**: Login, Dashboard, User Management, Roles & Permissions, System Config, Operation Logs, Profile
- **State**: GetX (`ApiService` singleton + `AuthService` token persistence)
- **User form**: edit mode first loads `GET /admin/user/{id}` for full phone/email and `role_ids`, never resubmitting masked list values; role multi-select comes from `/admin/role/options`
- **Dashboard**: Stats cards, trend line chart (fl_chart), pie chart, recent activity log
- **Export**: Excel/PDF with non-removable copyright info
- **Batch Ops**: Multi-select batch delete, batch enable/disable
- **Theme**: Material 3 light/dark dual theme

### HarmonyOS Mobile Client

- **Pages**: Login, Dashboard, User List/Detail, Profile
- **Auth**: JWT Bearer + silent token refresh on 401, auto-redirect to login on refresh failure
- **Storage**: Token managed via AppStorage

## Development Rules

- No leading `\` on global function/class references — use `use` imports
- All PHP files must include the copyright header
- All config files must include inline comments
- Primary keys must be generated at the application layer via snowflake — no auto-increment
- All IDs in API parameters and responses must be encoded/decoded via hashids
- AdminPermission middleware uses Redis cache for user permissions (key `perm:<perm_version>:<id>`, TTL=60s), eliminating N+1 query bottlenecks; an enabled `super_admin` role yields the wildcard `['*']`; role/permission/user-role changes call `RbacService::invalidatePermissionCaches()` to increment `perm_version` and invalidate all of them
- Session revocation goes through `SessionService::revokeUser()`: write the `user_pwd_changed:<id>` watermark, blacklist `user_tokens` / `user_refresh_tokens` ZSET members with their remaining TTL, and clear `user_refresh_rotations` and permission caches. It runs on password change, disable, delete, batch delete and batch disable, always **before the database write**; if revocation fails the write is aborted and 503 is returned
- Role assignment: `role_ids` (hashid array) may contain only roles whose permissions are a subset of the actor's; non-super admins cannot assign `super_admin`, operate on higher-permission accounts, or bypass boundaries with disabled roles
- Decrypt and validate user/profile writes before saving: `phone` ≤ 20, `email` ≤ 254, `real_name` ≤ 50
- Excel import is asynchronous: after validation it acquires the Redis `import_users_lock` (`SET NX EX 1800`, 409 when busy), stores the file with mode `0600` under `runtime/imports/`, enqueues it and returns 202 + `job_id`; a single `import-worker` process consumes the queue serially, and `GET /admin/import/status/{job}` lets only the creator poll `queued`/`processing`/`completed`/`failed`; Redis failures fail closed (503/500) — imports are never run without the lock; `role_ids` and user rows share one transaction
- Excel export writes data cells as explicit strings to block formula injection; `conditions` must be an array of known columns with scalar values; unknown tables, non-string titles or invalid columns return 422
- Password hashes always use `password_hash(..., PASSWORD_BCRYPT, ['cost' => 10])` so the cost matches the login dummy hash and is unaffected by PHP 8.4+ changing the default cost to 12
- Translation keys are passed as `trans('key')` without a `messages.` prefix (Symfony's domain is a separate argument)
- PHP 8.0–8.6 compatibility: avoid 8.1+ syntax (`never` return types, readonly promotion, etc.); `support/Db.php` provides the Capsule database entry point without the `webman/database` plugin (which requires PHP 8.1+)

## Deployment

### Quick Start (4 services)

The root `docker-compose.yml` orchestrates `nginx`, `app`, `mysql` and `redis` for local or single-host trials:

```bash
cp .env.docker .env
docker compose up -d
```

> **⚠ Local trial only**: the default passwords/keys in `.env.docker` are public, deliberately invalid placeholders; replace them before use and never expose this stack directly to the public internet. Use the `deploy/` stack below for production.

### Production (single machine, 6 services)

The production stack lives in `deploy/` and runs `nginx`, `app`, `init` (one-shot bootstrap), `mysql`, `redis` and `backup` (daily automatic backups) on one machine. No full-text search cluster is used.

| Service | Description |
|------|------|
| `nginx` | 80/443, TLS termination, static site, reverse proxy to `app:8791`; logs to stdout/stderr |
| `app` | webman PHP 8.0–8.6 application (default 8.3), listens on 8791 inside the container network only |
| `init` | One-shot bootstrap: schema and admin user, then exits |
| `mysql` | MySQL 8.0 with data on a host bind mount; error/slow logs to stderr |
| `redis` | Redis 7 with AOF persistence on a host bind mount; 384M container / `--maxmemory 256mb --maxmemory-policy noeviction` |
| `backup` | Least-privilege daily database + upload backup into `deploy/data/backups`, 30-day retention; deletes operation logs older than 180 days |

```bash
cd deploy
./generate-secrets.sh          # master .env, per-service env files, keys, self-signed TLS cert, admin password
docker compose up -d --build
```

- **Per-service env isolation**: `deploy/env/{app,init,mysql,redis,backup}.env` (directory `700`, files `600`); the master `deploy/.env` only holds compose interpolation values (domain, ports, `APP_UID`/`APP_GID`). The app container never sees the MySQL root password or the bootstrap admin password. The generator updates known keys in place, appends missing ones, and preserves custom entries.
- `generate-secrets.sh` is idempotent and only fills in missing values. It creates `deploy/secrets/rsa_public_key.pem` and `deploy/secrets/admin_password.txt`; the RSA private key goes into `RSA_PRIVATE_KEY` in `app.env`.
- `--regenerate` archives the current `deploy/.env`, `deploy/env/` and `deploy/secrets/` to `deploy/secrets/archive/<timestamp>/`, then rotates application secrets (JWT/ENCRYPTION/RSA/Redis) by default while preserving `HASHIDS_SALT`, `ENCRYPTABLE_KEY`, the existing TLS certificate (real-domain certificates are never overwritten), `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD` and the admin password, so an existing database keeps working. Rotate Hashids explicitly with `--rotate-hashids` (IDs in old links stop resolving); use `--rotate-encryptable` to rotate the field-encryption key (the old key is appended to `ENCRYPTION_PREVIOUS_KEYS`, so existing data remains readable; remove the old key only after re-encrypting the data), `--rotate-tls` to rotate TLS, `--rotate-db` for database passwords (the script prints the manual `ALTER USER` commands), and `--reset-admin` to reset the admin password.
- **Host ownership**: `app`/`init` run as `${APP_UID:-1000}:${APP_GID:-1000}`; the script writes `id -u`/`id -g` into the master `.env`, so `deploy/data/{runtime,upload}` stays writable for the host user.
- **Logs**: Nginx and MySQL log to stdout/stderr and Docker rotates them at `10m × 3`; inspect with `docker compose logs -f app`. Host persistent directories are `deploy/data/{mysql,redis,runtime,upload,backups}`.
- **Resource limits**: compose sets per-service CPU/memory/pids limits (app 1.0/512M/256, init 0.5/256M/128, mysql 1.5/768M/512, redis 0.5/384M/128, nginx 0.5/128M/128, backup 0.5/256M/128). The Redis container's 384M pairs with `--maxmemory 256mb --maxmemory-policy noeviction`, leaving 128M of headroom for AOF rewrite/fork, client buffers and fragmentation; change both values together (e.g. `--maxmemory 512mb` with a 640M container). `noeviction` keeps security keys such as blacklists, watermarks and permission caches from being evicted under memory pressure; when memory fills, affected requests fail closed and raise an alert.
- TLS defaults to a self-signed certificate for `DOMAIN` (`localhost` by default). Replace `deploy/secrets/tls/fullchain.pem` and `privkey.pem` with real-domain certificates; existing certificates are not overwritten (`--rotate-tls` excepted). Port 80 only serves `/.well-known/acme-challenge/` and redirects everything else to HTTPS. HSTS is commented out by default; enable it after a real domain certificate is configured.
- Automatic backup: the `backup` service uses the least-privilege `backup_reader` user to run `mysqldump --single-transaction --no-tablespaces` daily and archives `deploy/data/upload` as tar.gz into `deploy/data/backups`, keeping both for 30 days. It also deletes operation logs older than 180 days (at most 10,000 rows per run). The in-app `log-cleanup` process (no listening port, `count=1`) cleans the same table on startup and then daily in 10,000-row batches, up to 10 batches (100,000 rows) per run, as a fallback. The `import-worker` process (`count=1`) consumes the Redis import queue serially, recovers unfinished jobs on startup and removes expired job files.
- Startup order: `nginx` waits for the app health check via `depends_on.app.condition: service_healthy`, avoiding 502s during startup.
- Offsite backup: backups stay on the DB host disk by default. Host cron calls `deploy/offsite-sync.sh`, which reads `OFFSITE_TARGET` from `deploy/.env` and supports rsync (`user@host:/path/`) and rclone (`rclone:remote:path`); it refuses an unset target or empty backup directory and excludes in-progress temp files. See "Offsite copies" in `deploy/README.md` for the cron example and pre-run checklist.
- RSA public key: `GET /api/v1/auth/public-key` returns the current public key. Flutter fetches it before login and falls back to the embedded key on failure; after `--regenerate` rotates the keypair, verify the endpoint is reachable and rebuild clients that rely on the embedded fallback.

The PHP image is built from `Dockerfile`, based on `php:${PHP_VERSION}-cli-alpine` (`ARG PHP_VERSION` defaults to 8.3; pass 8.0–8.6) with OPcache enabled and the redis/zip/gd extensions installed (GD with FreeType and JPEG). Dependencies are not pinned via `composer.lock`; they resolve to versions compatible with the PHP version in use.

### CI/CD

GitHub Actions CI pipeline: `.github/workflows/ci.yml`

- PHP syntax check (`php -l`) + PHPUnit tests across a PHP 8.0–8.6 matrix (each version resolves compatible dependencies; 76 tests / 139 assertions locally, 17 DB cases skipped locally and executed in CI with MySQL 8.0 + Redis 7 services, `zip` extension installed and `DB_PASSWORD=root`; includes `LockKeyTest`, `RefreshRotationCacheTest`, `ProcessConfigTest`, `SessionServiceTest`, `OperationLogFilterTest`, `UserMaskHelperTest`, `ImportSizeGuardTest`, `RbacBoundaryTest`, `ConfirmThrottleTest`, `PdfExportLimitTest`, `ImportAsyncTest`, `InstallEnvTest`, `SecurityFilterMetaTest`)
- Flutter static analysis (`flutter analyze`)
- Docker image build + PHP extension checks (redis/zip/gd, GD FreeType/JPEG) + root and `deploy/` Compose config validation + `nginx -t` for both Nginx configs

### Database Backup

The production stack's `backup` service writes daily database and upload backups to `deploy/data/backups` (30-day retention) and deletes operation logs older than 180 days; the in-app `log-cleanup` process performs the same daily purge (up to 10 batches × 10,000 rows per run). Offsite copies are synced by host cron via `deploy/offsite-sync.sh` (reads `OFFSITE_TARGET`). The two scripts below are for a host with direct database access.

`database/backup/` directory:

- `backup.sh` — mysqldump + gzip backup, auto-clears backups older than 30 days
- `restore.sh` — interactive restore, lists available backups for selection

### Nginx Security

See `docs/nginx-security.conf` for production reverse-proxy security hardening. Static asset locations repeat `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` and `Cache-Control` (an `add_header` in a location replaces inherited headers); `/open-admin/`, `/open-admin/en/` and `/apidoc/` each get a dedicated CSP (same-origin default, inline scripts allowed, busuanzi allowed on the site, frames denied, form-action self). CI runs `nginx -t` on both this config and `deploy/nginx/default.conf`.

## Open Source Needs Your Support

| WeChat | Alipay |
|:---:|:---:|
| ![WeChat](../weixinpay.png "WeChat") | ![Alipay](../alipay.png "Alipay") |

## Open Source vs Commercial

`open-admin` is a complete, runnable open-source edition: all 12 feature domains, 18 defense layers, the Flutter Web admin and the HarmonyOS client ship in the open-source edition — no feature gating. The commercial edition shares the same source baseline and adds commercial licensing, delivery, support and customization; commercial use (including visual assets) requires written authorization.

| Dimension | Open Source (this repository) | Commercial |
|-----------|-------------------------------|------------|
| Feature scope | All 12 domains: auth, dashboard, users, roles & permissions, config, audit, import/export, upload, security, ops, i18n and multi-client apps | Same source baseline, no closed-source modules; customization on request |
| Backend & clients | webman v2 + Flutter Web + HarmonyOS ArkTS | Same |
| PHP version | 8.0–8.6 (8.0 uses the webman 1.6 compatibility line; 8.2+ recommended for production) | 8.0–8.6 (same) |
| Security baseline | JWT + RBAC + 18 defense layers + operation audit + role-edit permission boundary + fail-closed session revocation | Same |
| Tests & CI | 76 PHPUnit tests / 139 assertions (17 DB cases skipped locally, all run in CI with MySQL 8.0 + Redis 7); PHP 8.0–8.6 matrix | Same |
| License | Code MIT; visual assets non-commercial ([ASSETS-LICENSE.md](../../ASSETS-LICENSE.md)); personal study/research and non-commercial use | Commercial license: commercial use of visual assets, commercial delivery & technical support, custom development |
| Support | GitHub Issues community support | Commercial support and delivery via **erik@erik.xyz** |
| Best for | Personal learning, open-source projects, internal prototypes | Commercial deployments needing visual-asset licensing, customization and support |

**Commercial licensing and delivery: erik@erik.xyz**

## 项目授权 / Project License

代码以 [MIT License](../../LICENSE) 开源。

Copyright (c) 2026 erik, erik@erik.xyz, https://erik.xyz

- 可自由使用、复制、修改、合并、发布、分发、再许可和销售本项目代码，需保留版权与许可声明。
- 视觉资产（项目宠物、图片、图标、表情等）不随代码的 MIT 许可开源，适用 [ASSETS-LICENSE.md](../../ASSETS-LICENSE.md)。
- 第三方组件仍遵循其各自原有的许可证。

**English:** The source code is released under the [MIT License](../../LICENSE). Visual assets are not covered by the MIT license and remain under [ASSETS-LICENSE.md](../../ASSETS-LICENSE.md). Third-party components retain their original licenses.
