# Open Source vs Commercial

> Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz

`open-admin` is a complete, runnable open-source edition: all 12 feature domains, 18 defense layers, the Flutter Web admin and the HarmonyOS client ship in the open-source edition — no feature gating. The commercial edition shares the same source baseline and adds commercial licensing, delivery, support and customization.

## Overview

| Dimension | Open Source (this repository) | Commercial |
|-----------|-------------------------------|------------|
| Feature scope | All 12 domains: auth, dashboard, users, roles & permissions, config, audit, import/export, upload, security, ops, i18n and multi-client apps | Same source baseline, no closed-source modules; customization on request |
| Backend & clients | webman v2 + Flutter Web + HarmonyOS ArkTS | Same |
| PHP version | 8.0–8.6 (8.0 uses the webman 1.6 compatibility line; 8.2+ recommended for production) | 8.0–8.6 (same) |
| Security baseline | JWT + RBAC + 18 defense layers + operation audit + role-edit permission boundary + fail-closed session revocation | Same |
| Tests & CI | 76 PHPUnit tests / 139 assertions (17 DB cases skipped locally, all run in CI with MySQL 8.0 + Redis 7); PHP 8.0–8.6 matrix | Same |
| License | Code MIT; visual assets non-commercial (personal study/research and non-commercial use only) | Commercial license: commercial use of visual assets, commercial delivery & support, custom development |
| Support | GitHub Issues community support | Commercial support and delivery: erik@erik.xyz |
| Best for | Personal learning, open-source projects, internal prototypes | Commercial deployments needing visual-asset licensing, customization and support |

**Commercial licensing and delivery: erik@erik.xyz**

## Open-source capabilities

- **Auth & permissions**: click captcha (atomic consumption), JWT with blacklist, account lockout, concurrent session limits and 60-second refresh rotation grace; method.path RBAC with permission-subset and target-management boundaries for both role assignment and role editing; built-in `super_admin` cannot be edited or deleted.
- **Data & audit**: Snowflake primary keys, Hashids IDs, automatic encryption of sensitive fields, automatic audit logging (PII masking, oversized bodies truncated).
- **Security**: 31 attack detectors (18 defense layers), Redis sliding-window rate limiting (login 10/min, captcha 30/min each), CSP and security headers, fail-closed 503 for API/admin when Redis is down.
- **Import & export**: async Excel import (202 + `job_id`, single `import-worker`), Excel/PDF export (formula-injection protection, sensitive-data masking, 5,000-row cap).
- **Observability**: `/health` (503 on dependency failure), Prometheus metrics, OpenAPI docs and `/apidoc/` explorer, single-machine Docker Compose production stack (`deploy/`), automated backup and offsite sync scripts.
- **Clients**: Flutter Web (desktop admin layout) and HarmonyOS ArkTS client (transparent token refresh, RSA-encrypted login/password/phone/email).

## Open-source version history

Full version log on the site: https://package.erik.xyz/open-admin/en/#changelog — releases on GitHub: https://github.com/erikwang2013/open-admin/releases .

Current version: **v2.1.14** (2027-01-02) — PHP 8.0–8.6 support and full audit fixes.
