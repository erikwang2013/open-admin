> Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
>
> [中文](SECURITY.md) | [English](SECURITY.en.md)

# Security Architecture Design

## 1. Defense-in-Depth Overview

The system adopts a 7-layer defense-in-depth model that filters malicious requests layer by layer from outside in, ensuring that if any single layer fails, subsequent defenses still provide a fallback.

The full middleware chain executes in the following order (see `config/middleware.php`):

```
请求 → Cors → Locale(Accept-Language) → SecurityMiddleware (erikwang2013/security-php, 31种检测器) → RateLimit → [路由组中间件: AdminAuth → AdminPermission → OperationLog] → Controller
```

| Layer | Middleware/Mechanism | Defense target |
|----|--------|---------|
| 1 | SecurityMiddleware (erikwang2013/security-php) | 31 attack detectors + HTTP method validation + request body size limit + Content-Type validation + CSRF + IP attack-escalation blacklist |
| 2 | Cors | Cross-origin security + security response header injection |
| 3 | RateLimit | Redis sliding window rate limiting, prevents brute force |
| 4 | AdminAuth | JWT authentication + blacklist logout + account status/password-watermark checks (fail closed) |
| 5 | AdminPermission | RBAC method.path granularity authorization + versioned permission cache |
| 6 | OperationLog | Operation audit + client source tracking |
| 7 | Data encryption | Hashids ID obfuscation + Encryptable DB encryption + EncryptionService transport encryption |

The frontend (Flutter) performs its own independent input validation; the backend never trusts it, and every layer defends independently.

---

## 2. Attack Detection Engine

## 2. Attack Detection Engine (erikwang2013/security-php)

Attack detection has been migrated from the in-house SecurityMiddleware to the dedicated `erikwang2013/security-php` v1.1+ security package, providing **31 detectors** across 5 major attack categories.

### 2.1 Detector Categories

**Injection attacks (11):** XSS, SQL injection, command injection, NoSQL injection, LDAP injection, XPath injection, JNDI/Log4Shell, SSI server-side includes, GraphQL injection, SSTI template injection

**Protocol & request attacks (9):** SSRF, XXE, HTTP response header injection, Host header attack, Request Smuggling, Open Redirect, CORS bypass, WebSocket hijacking, DNS Rebinding

**HTTP protocol-layer validation (6):** HTTP method validation (405), request body size limit (413), Content-Type validation (415), CSRF Origin check, IP attack-escalation blacklist, sensitive data leak detection

**Data & serialization attacks (5):** PHP deserialization, CSV formula injection, email header injection, JWT attacks (structural analysis), JS Prototype Pollution

**File & path attacks (2):** path traversal, malicious file upload

### 2.2 Handling Modes

Each detector independently supports two modes:
- `block` — blocks immediately upon detection, returning the configured status code
- `log` — only logs without blocking (`header_injection`, `ssti`, `nosql_injection` default to log mode to prevent false positives; `dns_rebinding` and `csrf_origin` are also in log mode so default `DOMAIN=localhost` deployments and cross-origin clients are not falsely blocked)

`SecurityFilter` passes `content_type`, `content_length`, `host` and `origin` explicitly through `$meta`: resident webman processes have no `$_SERVER` request values, and omitting them silently disables the Content-Type (415), CSRF Origin, DNS Rebinding and Body Size (413) detectors.

### 2.3 IP Attack-Escalation Blacklist

An IP that triggers 5 attack detections within 60 seconds is automatically banned for 15 minutes. The storage backend is selectable among Redis (distributed), File (single-machine JSON), or Cache (high-concurrency separate files); the current config uses `SecurityRedisStorage`, which reuses the `support\Redis` singleton (reads `REDIS_HOST/PORT/PASSWORD/DB` and `REDIS_PREFIX`, key prefix `security:`). The package's built-in `type=redis` only accepts an injected `redis_instance` and otherwise connects to default 127.0.0.1, which fails inside containers. Guard/storage failures are logged only and never block health checks or metrics (`/api/` and `/admin/` still fail closed via rate limiting and auth).

### 2.4 Security Logs

File location: `runtime/logs/security.log` (auto-rotated, 10MB per file)

---

## 4. Response Security Headers

All headers are injected in the `Cors` middleware and appended to every response via `$response->withHeaders()`.

| Header | Value | Purpose |
|----|-----|------|
| Access-Control-Allow-Origin | `*` | Allows any origin to cross-origin request (intranet admin panel scenario) |
| Access-Control-Allow-Methods | `GET,POST,PUT,DELETE,OPTIONS` | Allowed method set |
| Access-Control-Allow-Headers | `Authorization,Content-Type,Accept-Language` | Allowed custom headers |
| Access-Control-Max-Age | `86400` | Preflight request cache for 24 hours |
| X-Content-Type-Options | `nosniff` | Disables browser MIME sniffing |
| X-Frame-Options | `DENY` | Blocks all iframe embedding, prevents clickjacking |
| X-XSS-Protection | `1; mode=block` | Enables the browser's built-in XSS filter and blocks page rendering |
| Referrer-Policy | `strict-origin-when-cross-origin` | Sends the full URL on same-origin, domain only on cross-origin |
| Permissions-Policy | `camera=(), microphone=(), geolocation=()` | Disables camera/microphone/geolocation APIs site-wide |

OPTIONS preflight requests return an empty 204 response directly without entering the subsequent middleware chain.

### 4.2 Content-Security-Policy (CSP)

Injected in the Cors middleware together with the other security headers, providing defense in depth by limiting the resource origins the browser may load and execute.

| Header | Value | Purpose |
|----|-----|------|
| Content-Security-Policy | `default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'` | Restricts resource origins for scripts/styles/images/connections/frames/forms etc. |
| X-Permitted-Cross-Domain-Policies | `none` | Blocks Adobe Flash/PDF cross-domain policy file loading |

CSP policy highlights:
- `default-src 'self'`: defaults to same-origin resources only
- `script-src 'self' 'unsafe-inline' 'unsafe-eval'`: allows same-origin scripts + inline scripts (required by Flutter Web) + eval (required for Flutter Web debugging)
- `frame-ancestors 'none'`: blocks iframe embedding by any page; double protection with X-Frame-Options: DENY
- `base-uri 'self'`: restricts the `<base>` tag to same-origin only
- `form-action 'self'`: restricts form submissions to same-origin only

---

## 5. Rate Limiting Strategy

### Algorithm

Redis Sorted Set sliding window + atomic Lua scripts; key operations:

```lua
-- 1. 清理窗口外的旧记录
redis.call('ZREMRANGEBYSCORE', KEYS[1], 0, windowStart)
-- 2. 检查当前窗口计数
local count = redis.call('ZCARD', KEYS[1])
-- 3. 超限则返回 {0, count}，未超限则 ZADD 并返回 {1, count+1}
if count >= limit then return {0, count} end
redis.call('ZADD', KEYS[1], now, now . '.' . random)  -- 随机后缀避免同毫秒覆盖
redis.call('EXPIRE', KEYS[1], window + 10)
```

Lua scripts execute single-threaded on the Redis server, making them **inherently atomic** and eliminating TOCTOU (Time-of-check to Time-of-use) race conditions.

### Rate Limit Configuration

| Route | Limit | Window | Scenario |
|------|------|------|------|
| Default (all routes) | 60/min | 60s | General API |
| `/api/v1/auth/login` | 10/min | 60s | Login (brute-force protection) |
| `/api/v1/captcha/generate` | 30/min | 60s | Captcha generation (per IP) |
| `/api/v1/captcha/verify` | 30/min | 60s | Captcha verification (per IP) |

> The poster-php package's built-in cross-key limiter identifies clients by `session_id()/REMOTE_ADDR`; both are empty in the webman resident process, so every request collapses to a shared `cli` quota (30/min). Normal logins would starve each other and attackers could take login down; the limiter is disabled in `config/poster.php` and replaced by the per-IP limits above.

### Response Headers

When rate limiting triggers, HTTP 429 is returned with a JSON body:
```json
{"code": 429, "message": "请求过于频繁，请稍后再试", "data": []}
```

All responses (including normal ones) carry the following headers:

| Header | Description |
|----|------|
| X-RateLimit-Limit | Max requests allowed in the current window |
| X-RateLimit-Remaining | Requests remaining in the current window |
| X-RateLimit-Reset | Unix timestamp when the window resets |
| Retry-After | Only present when rate limited; suggested seconds to wait |

### Degradation Strategy

When Redis is unhealthy (connection timeout, unavailable, etc.), `/api/` and `/admin/` requests **fail closed** with HTTP 503, while non-API paths such as `/health` and `/metrics` still pass through so monitoring and probes keep working:

```php
try {
    $result = Redis::eval($lua, ...);
} catch (\Throwable $e) {
    if (str_starts_with($path, '/api/') || str_starts_with($path, '/admin/')) {
        return json(['code' => 503, 'message' => '服务暂时不可用，请稍后再试', 'data' => []])->withStatus(503);
    }
    return $handler($request); // 非 API 路径放行，保证监控可用
}
```

When rate limiting or authentication fails, availability is traded for safety: API requests are refused while Redis is down, preventing bypass of rate limits and the token blacklist.

### 5.4 Account Lockout Mechanism

On top of rate limiting, the login endpoint adds an **account lockout** mechanism to prevent targeted brute-force attacks against specific users.

**Lockout keys** (`AuthController::lockKeys()` is the single source):

| Case | Lock key | Failure counter key |
|------|----------|---------------------|
| Username exists | `account_lock:u:<userId>` | `login_fail:u:<userId>` |
| Username unknown | `account_lock:n:<md5(lower(trim(username)))>` | `login_fail:n:<md5(lower(trim(username)))>` |

Unknown usernames are counted by the md5 of the normalized username, so no database row is needed for nonexistent accounts; case and leading/trailing whitespace variants collapse into the same key. Both keys carry a 900-second (15-minute) TTL and expire on their own.

**Lockout flow**:

```
Login failure → Redis INCR login_fail:{u|n}:{...}, TTL=900s on the first failure
5 consecutive failures → Redis SETEX account_lock:{u|n}:{...} 900 1
            → return 429 "account locked, try again in 15 minutes"
            → clear the counter DEL login_fail:{u|n}:{...}
```

**Behavior during lockout**:

During the lockout, all login requests return 429 directly without password verification, fully blocking brute-force attempts. A successful login clears the failure counter and lock key.

**Config constants**:

| Constant | Value | Meaning |
|------|-----|------|
| MAX_LOGIN_ATTEMPTS | 5 | Max consecutive failures |
| LOCKOUT_DURATION | 900 | Lockout duration (seconds), i.e. 15 minutes |

Note: for existing users account lockout is keyed by `userId`, and for unknown usernames by the normalized name, never by IP, so attackers cannot bypass it by changing IPs. Combined with IP rate limiting (10/min) it forms two layers of protection:
- IP layer: the 10/min rate limit blocks distributed brute force
- Account layer: the 5-failure lockout blocks targeted brute force

---

## 6. Authentication and Authorization

### 6.1 JWT Authentication

Implemented by the AdminAuth middleware, mounted on route groups that require authentication.

**Configuration** (`config/plugin/erikwang2013/jwt/jwt`, injected from `.env`):

| Parameter | Value | Description |
|------|-----|------|
| Algorithm | HS256 | HMAC-SHA256 symmetric signing |
| Secret | `JWT_SECRET_KEY` | Injected via environment variable; must be changed in production |
| access_token TTL | 7200s (2h) | `JWT_TTL` |
| refresh_token TTL | 1209600s (14d) | `JWT_REFRESH_TTL` |
| Issuer | `open-admin` | `JWT_ISSUER` |
| Audience | `open-admin` | `JWT_AUDIENCE` |

**Token extraction**: taken from the `Authorization: Bearer <token>` header; strip the `Bearer ` prefix to get the raw JWT.

**Authentication flow**:
1. Empty token → 401 immediately `{"code": 401, "message": "未登录"}`
2. Check the Redis blacklist `jwt_blacklist:{md5(token)}` → hit → 401 `Token已失效，请重新登录`; Redis error → 503
3. JWT decode → failure (expired/signature mismatch) → 401 `Token已过期或无效`; only `token_type=access` is accepted (legacy tokens without the field are treated as access)
4. Load `AdminUser` from the database → missing user or `status != 1` → 401 `账号不存在或已被禁用`; database error → 503. Access tokens already issued for a deleted/disabled user therefore stop working immediately
5. Read the password-change watermark `user_pwd_changed:{adminId}` → `iat_ms (old tokens fall back to iat) <= watermark` → 401 `Token已失效，请重新登录`; Redis error → 503
6. Success → inject `$request->adminId` and `$request->adminUsername`

**Blacklist mechanism**: on logout, `md5(token)` is written to Redis with the TTL set to the JWT's remaining validity. When Redis fails, `AdminAuth` cannot read the blacklist and returns 503 (fail closed) instead of allowing tokens that may have been logged out. The account-status check fails closed too: any database or watermark read error returns 503, never passes through a token whose state cannot be confirmed.

**Login-side protection**: the captcha marker `captcha_verified:{key}` is consumed by the login endpoint with an atomic `DEL`; only a request receiving 1 proceeds, so concurrent reuse of the same marker lets exactly one login through. Before password verification the password length is checked once; when it is valid, `password_verify` always runs, against a fixed cost-10 dummy bcrypt hash when the user does not exist or the stored hash is empty, flattening the timing difference between existing and nonexistent accounts to prevent enumeration (invalid lengths are rejected as bad credentials without bcrypt). If Redis is unavailable while consuming the marker, login returns 503 rather than proceeding without the marker.

**Refresh token rotation**: every successful `/api/v1/auth/refresh` issues a new access/refresh pair and immediately blacklists the old refresh_token. To tolerate concurrent requests and client retries, the server caches the new pair for 60 seconds under the md5 of the old token (`refresh_rotation:<md5>`): resubmitting the same old token within the grace period returns the same pair instead of rotating again, and after 60 seconds it is rejected as blacklisted. Before refreshing, the server checks the password-change watermark `user_pwd_changed:<userId>`; a token issued before the watermark (set by password change, disable, delete, etc.) returns 401.

Concurrent rotation is serialized by `refresh_lock:<md5>` (`SET NX EX 5`, released with a Lua compare-and-delete). A request that fails to take the lock waits briefly for the cache; if it appears it reuses the same pair, otherwise it returns 409. The lock holder writes the cache before blacklisting the old token. When reading the cache, if either cached token is blacklisted the server deletes the cache and returns 401, so logout or a password change cannot be undone through the cache. Each user tracks their own rotation keys in `user_refresh_rotations:<userId>` (TTL 120 seconds); logout and password changes blacklist cached pairs and clear the rotation caches/set. Clients should refresh serially; the HarmonyOS client uses single-flight refresh for concurrent 401s so all requests share one result.

**Logout**: `POST /admin/profile/logout` requires a `refresh_token` and validates that its `token_type` is `refresh` and its `sub` matches the current account (missing or invalid returns 422). The server blacklists the current access and refresh tokens, removes them from the `user_tokens` / `user_refresh_tokens` sets, and clears all `refresh_rotation:*` cache keys of that user so an old refresh token cannot be replayed into a valid cached pair.

### 6.2 Concurrent Session Limit

To prevent leaked tokens from being abused across multiple devices, the system limits how many valid tokens a single user can hold concurrently.

**Limiting logic**:

```
Login success → issue new token
         → count the user's valid tokens: Redis ZCARD user_tokens:{userId}
           (ZSET members are md5(token), scores are expiry timestamps)
         → ZREMRANGEBYSCORE to drop expired members
         → ZADD user_tokens:{userId} <exp> <md5(new_token)>
         → if ZCARD > 3 (MAX_CONCURRENT_SESSIONS):
            → ZRANGE the member with the smallest score (earliest expiry)
            → ZREM user_tokens:{userId} <md5(oldest_token)>
            → SETEX jwt_blacklist:{md5(oldest_token)} <remaining_ttl> 1
         → EXPIRE user_tokens:{userId} <access TTL + 3600>
```

refresh_tokens are also tracked in the `user_refresh_tokens:{userId}` ZSET (score = expiry timestamp) so logout and password changes can revoke them together.

Redis runs with `maxmemory-policy noeviction`: security keys such as the blacklist, watermark and permission cache all carry TTLs, and an LRU eviction policy could evict them under memory pressure and weaken revocation. With `noeviction`, writes fail once memory is full, and auth/rate-limiting/import paths fail closed with 503 so monitoring can trigger capacity or cleanup work instead of silently losing security state.

**Config constants**:

| Constant | Value | Meaning |
|------|-----|------|
| MAX_CONCURRENT_SESSIONS | 3 | Max concurrent tokens per user |

**Forced logout scenario**: when a user logs in on a 4th device, the token from the 1st device is forcibly blacklisted, and subsequent requests return 401 "Token已失效，请重新登录".

On logout, the current token is removed from the sorted set. When a token expires naturally, the Redis key expires automatically and expired members are pruned on the next login.

### 6.3 RBAC Permission Model

Implemented by the AdminPermission middleware.

**Data model**: three-level association User -> Role -> Permission

- `erik_admin_user` (users table)
- `erik_admin_user_role` (user-role association table)
- `erik_admin_role` (roles table)
- `erik_admin_role_permission` (role-permission association table)
- `erik_admin_permission` (permissions table)

**Permission types**:
| type | Meaning | Example |
|------|------|------|
| 1 | Menu permission | Controls left navigation visibility |
| 2 | Button permission | Controls in-page action buttons (add/edit/delete) |
| 3 | API permission | Controls backend endpoint access |

API permission identifier format: `{method}.{path}`

For example:
- `post.admin/user` — create user
- `put.admin/user` — edit user
- `delete.admin/user` — delete user
- `get.admin/user` — view user list

**Authorization flow**:
1. `$request->adminId` empty → allow (route has no auth prerequisite configured)
2. Get user → enabled roles (skip disabled roles with `status=0`) → permission list (`perm:<perm_version>:<id>` cache for 60 seconds)
3. A user holding the enabled `super_admin` role → wildcard permission `['*']`, allow directly
4. Build `strtolower(method) . '.' . trim(path, '/')` → compare against the permission list
5. No match → 403 `{"code": 403, "message": "无权限访问"}`

The permission cache key carries a global version: after a role, permission or user-role change, `RbacService::invalidatePermissionCaches()` increments `perm_version`, so old-version keys are no longer read and expire naturally within 60 seconds. Permission tightening therefore cannot keep hitting a stale cache.

**Grant boundaries (RbacService)**: when assigning roles, every permission of the proposed roles (including permissions carried by disabled roles) must be in the non-super-admin actor's own permission set, and `super_admin` cannot be assigned; editing/deleting/batch-deleting/batch-enabling/disabling a user requires all of the target's roles (including disabled ones) to be grantable, otherwise 403 `无权管理该用户`. `GET /admin/role/options` only returns enabled roles the current admin can assign. Disabled roles participate in boundary checks so a disabled high-permission role cannot be planted and later enabled to escalate.

**Role-edit boundary**: `RoleController::store/update/destroy` check via `RbacService::canGrantPermissions()` that the actor holds the target role's current permissions and the requested permissions (super-admin exempt), so a non-super-admin cannot add every permission to their own role; the role list returns selected `permissions` for the edit dialog. `PermissionController::store` rejects slugs containing `*`, and `AdminPermission` / `RbacService` ignore `*` rows in ordinary roles (wildcards only come from an enabled `super_admin` role).

**Password re-confirmation**: BaseController provides `confirmPassword()`. Deleting users/roles/permissions/configs, batch delete and similar sensitive operations additionally require the current password at the controller layer, preventing unauthorized actions after session hijacking. Failed confirmations are counted under `pwd_confirm_fail:<id>` with an atomic Lua `INCR` + first-time `EXPIRE`, capped at 5 per 300 seconds; after that, confirmation is rejected for 5 minutes, and a successful confirmation clears the counter. Password change in the profile (`updatePassword`) reuses the same `consumePasswordConfirmAttempt()` / `clearPasswordConfirmThrottle()` throttle so a hijacked session cannot brute-force the old password.

**Super-admin protection**: delete, batch delete and batch enable/disable reject the currently logged-in account (422), and a non-super-admin cannot modify, disable or delete a super-admin target or assign `super_admin` (403). Before writing, the system counts enabled users with `slug = super_admin`; if the operation would leave zero, the request returns 422 `系统必须保留至少一名启用的超级管理员`. The built-in `super_admin` role itself cannot be edited or deleted (403).

The "last enabled super admin" check and the write are serialized under a MySQL named lock: `GET_LOCK('open_admin:last_super_admin', 3)` with `RELEASE_LOCK` in `finally`. This covers `update` (status or role change, super-admin target, non-super actor), `destroy`, `batchDestroy` and both enable/disable paths of `batchStatus`, and re-reads the target roles inside the lock to recheck the permission boundary and super-admin protection; a lock timeout or database error returns HTTP 503 so the caller can retry. Named locks belong to the connection and are released by MySQL if it drops.

### 6.4 Session Revocation (SessionService)

On password change, user disable, delete, or batch disable/delete, `SessionService::revokeUser()` revokes every session of that user:

| Key | TTL | Purpose |
|----|-----|------|
| `user_pwd_changed:<userId>` | refresh lifetime + 60 seconds | Password-change watermark; refresh rejects tokens issued before it |
| `user_tokens:<userId>` / `user_refresh_tokens:<userId>` | access/refresh lifetime | ZSETs tracking issued access/refresh tokens; revocation blacklists each member, then deletes the sets |
| `jwt_blacklist:<md5(token)>` | remaining token lifetime (at least 1 second) | Access and refresh token blacklist |
| `user_refresh_rotations:<userId>` | 120 seconds | The user's 60-second rotation-cache keys, cleared on revocation |
| `perm:<perm_version>:<userId>` | 60 seconds | Permission cache; the version increments on role/permission/user-role changes, so old keys expire naturally |

`revokeUser()` returns `bool` and fails closed: if writing the watermark, blacklisting tokens or clearing rotation/permission caches fails, it returns `false`. Sensitive writes (password change, disable, delete, batch delete/disable) call revocation **before** the database write; on failure they abort and return 503, so the database can never change while old sessions remain valid. A role change without a password/status change does not revoke sessions; it only increments `perm_version`, invalidating permission caches as a whole. Non-critical Redis work is still caught and logged, but critical revocation and cache invalidation no longer degrade to best effort.

---

## 7. Audit Logs

### 7.1 Operation Logs

The OperationLog middleware automatically records operation logs for POST / PUT / DELETE requests. GET requests are not logged.

**Recorded fields**:

| Field | Source | Description |
|------|------|------|
| id | SnowflakeService::generate() | Globally unique ID |
| user_id | `$request->adminId` | Operator ID; 0 when not logged in |
| action | `$request->method()` | Same as method |
| method | `$request->method()` | POST / PUT / DELETE |
| path | `$request->path()` | Request path |
| ip | `$request->getRealIp()` | Client real IP |
| source | detectSource() | Client source platform |
| input | Request body (masked JSON) | Submitted operation data |
| created_at | `date('Y-m-d H:i:s')` | Operation time |

**Sensitive field filtering**: the request body is traversed recursively, and the values of the following fields are replaced with `***`:

`password`, `old_password`, `new_password`, `new_password_confirmation`, `token`, `secret`, `access_token`, `refresh_token`

**PII masking**: before writing, `OperationLog` recursively masks `phone`, `email`, `id_card`, `mobile` and `address` (phone keeps the first 3 and last 4 digits, email keeps the first character and domain, ID numbers are fully hidden), so audit logs never become a plaintext PII leak channel.

**Client source detection** (`detectSource()`), in priority order:

1. First reads the `X-Client-Platform` custom header (explicitly declared by native clients)
2. Falls back to User-Agent string inference (detection order in the `detectSource()` method):

| Platform | UA keywords |
|------|----------|
| iPadOS | `iPad` |
| macOS | `Macintosh`, `Mac OS` |
| Windows | `Windows` |
| Linux | `Linux` |
| iOS | `iPhone`, `iOS`, `CFNetwork` |
| Android | `Android` |
| HarmonyOS | `HarmonyOS`, `OpenHarmony` |
| Web | Fallback default |

**Length truncation**: request-body JSON over 60KB is cut on a UTF-8 boundary and suffixed with `...[truncated]`, so it never overflows the `TEXT` (64KB) column and silently drops audit rows.

**Fault tolerance**: logging errors do not block business requests (swallowed silently via `catch (\Throwable)`).

### 7.2 Security Logs

**File location**: `runtime/logs/security.log`

**Logged content**:
- Attack block logs: attack category, IP, path, field, source, payload snippet (first 200 chars)
- IP ban notifications: banned IP, trigger count

Logs are written with `FILE_APPEND | LOCK_EX` to ensure concurrency-safe writes.

---

## 8. Data Protection

The system uses a three-layer data protection strategy corresponding to the three stages of data flow.

### 8.1 Transport Layer — EncryptionService

`EncryptionService` uses the `erikwang2013/encryption` package to encrypt/decrypt sensitive fields in API requests/responses.

**Technical details**:
- Algorithm: `aes-256-cbc-hmac` (includes HMAC signing against tampering)
- Key: `ENCRYPTION_KEY` environment variable, auto-aligned to 32 bytes
- Used for: transmitting phone numbers, ID card numbers, etc. between clients and the API

**Masking helpers**:
- `maskPhone('13812341234')` → `138****1234`
- `maskEmail('abc@example.com')` → `a***@example.com` (username over 2 characters) or `a**@example.com`

### 8.2 Storage Layer — Encryptable Cast

The `AdminUser` model uses the `Erikwang2013\Encryptable\Encryptable` Eloquent cast on the following fields:

- `email` → cast as Encryptable, auto encrypt/decrypt
- `phone` → cast as Encryptable, auto encrypt/decrypt
- `id_card` → cast as Encryptable, auto encrypt/decrypt

Writes are automatically encrypted to ciphertext; reads are automatically decrypted to plaintext. The database column type is `VARCHAR(500)`, and ciphertext is stored in base64.

**Key separation**: `ENCRYPTABLE_KEY` is used independently of the transport-layer key (`ENCRYPTION_KEY`), so leaking one key does not compromise the other layer.

Key rotation: the `ENCRYPTION_PREVIOUS_KEYS` environment variable supports a comma-separated list of historical keys; old data is decrypted with historical keys on read and re-encrypted with the current key on write.

### 8.3 Display Layer — ID Obfuscation and Masking

**Hashids ID obfuscation**: `HashidsService` uses the `erikwang2013/hashids` package.

- Database BIGINT IDs returned by the public API are encoded as hash strings (e.g. `xK3mN9qR2pL7wV8b`)
- Clients send the hash string in requests; the backend decodes it to the raw ID automatically
- Salt injected via the `HASHIDS_SALT` environment variable; different salts produce completely different encode/decode results
- Minimum hash length is 16 characters, using a 62-character alphanumeric alphabet
- BaseController provides the convenience methods `encodeId()`, `decodeId()`, `encodeIds()`

**Export masking**: when exporting Excel/PDF (ExportController), sensitive fields are uniformly masked:
- Phone: `EncryptionService::maskPhone()` is length-aware — a 7-10 digit all-numeric landline keeps the first digit and last two, with everything between replaced by `*` (e.g. `1****67`); country-code or other formats use first 3 + `****` + last 4 (e.g. `138****1234`); values shorter than 7 digits are returned unchanged
- Email: `a***@example.com`
- ID card: fully masked as `********`

**Excel export protection**: export conditions must be an object whose keys are available columns of the target table and whose values are scalar, otherwise 422, preventing arbitrary columns/array conditions from reaching the query. Every cell is written as text via `setValueExplicit(..., TYPE_STRING)`, so values starting with `=`, `+`, `-` or `@` are never executed as Excel formulas (formula injection); header and data borders are written once. A single export is capped at 5,000 rows (query uses `LIMIT 5001` as a probe; over the cap returns HTTP 422); 5,000 rows × 9 columns uses about 65MiB in a 128M worker, close to the ceiling, so row and column limits should not be raised together.

**User import protection**: limited to a 5MB file, 2,000 data rows (2,001 including the header) and 32,000 cells. For `.xlsx`, a ZIP-expansion precheck runs before loading (returning 422 when `xl/**.xml` exceeds 8MB or cells exceed 32,000) to block zip bombs; for both `.xls` and `.xlsx`, worksheet metadata is read first and any sheet over 2,001 rows or rows × columns above 32,000 cells is rejected, keeping the whole workbook out of memory, with the actual row count rechecked after loading. Each row is validated independently (username 3-50, password 6-32, real name ≤50, phone ≤20, email ≤254, status 0/1); existing usernames are prefetched once, failed rows record the row number and a generic reason, and database errors are logged server-side only. Each row's user and role assignments run in one transaction and roll back on failure. Corrupt, unreadable or unparseable workbooks return 422 with a readable message and never leak exception internals.

Importing is asynchronous: after validation, `POST /admin/import/users` takes the Redis lock `import_users_lock` (`SET NX EX 1800`, preventing concurrent imports from bypassing duplicate checks), stores the file under `runtime/imports/` with mode `0600`, writes job metadata, enqueues the job and returns HTTP 202 with a `job_id`; a running job returns 409. A single `import-worker` process (`count=1`) consumes the Redis queue serially, so the CPU cost of hashing 2,000 bcrypt passwords no longer occupies HTTP workers; job state is polled through `GET /admin/import/status/{job}` (creator-only) and is one of `queued`/`processing`/`completed`/`failed`. Import fails closed when Redis is unavailable (503 while taking the lock, 500 on enqueue failure with the file/metadata/lock cleaned up) — imports are never run without the lock. On restart the worker recovers unfinished jobs from the processing list, a 60-second `processing_at` grace period prevents duplicate consumption during rolling restarts, and the 1,800-second lock TTL is the final backstop.

---

## 9. Key Management

All keys are injected via `.env` environment variables; config files read them with `getenv()` and include fallback defaults (safe for development only).

| Environment variable | Purpose | Package | Production requirement |
|----------|------|-----|---------|
| JWT_SECRET_KEY | JWT signing key | erikwang2013/jwt-webman | Random string of 64+ characters |
| JWT_ALGORITHM | JWT signing algorithm | Same as above | Keep HS256 |
| HASHIDS_SALT | ID encoding salt | erikwang2013/hashids | Random string |
| SNOWFLAKE_DATACENTER_ID | Datacenter ID (0-31) | erikwang2013/snowflake-php | Keep default for a single datacenter |
| ENCRYPTION_KEY | API transport-layer encryption key | erikwang2013/encryption | 32-byte random string |
| ENCRYPTABLE_KEY | DB storage-layer encryption key | erikwang2013/encryptable | 32-byte random string, different from the transport key |
| RSA_PRIVATE_KEY | Login-password RSA-2048 private key (Base64 PEM) | erikwang2013/encryption | Generated by the deploy script; never expose it |

**Security requirements**:
- `.env` is in `.gitignore`; committing it to the repository is strictly forbidden
- `.env.example` is a public template and contains no real keys
- All default keys **must** be replaced with random strings in production
- The single-machine production stack uses `deploy/generate-secrets.sh` to create `deploy/env/{app,init,mysql,redis,backup}.env` (directory `700`, files `600`), `deploy/.env` and `deploy/secrets/`; `deploy/.env`, `deploy/env/` and `deploy/secrets/` are all in `.gitignore`. Environment variables are isolated per service, so the app container never holds the MySQL root password or the bootstrap admin password
- `--regenerate` archives the old `.env`, `env/` and `secrets/` to `deploy/secrets/archive/<timestamp>/`, then rotates application secrets (JWT/ENCRYPTION/RSA/Redis) by default, preserving `HASHIDS_SALT`, `ENCRYPTABLE_KEY`, the existing TLS certificate, `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD` and the admin password so an existing database keeps working. Rotate the Hashids salt explicitly with `--rotate-hashids` (IDs in old links stop resolving); use `--rotate-encryptable` to rotate the field-encryption key (the old key is appended to `ENCRYPTION_PREVIOUS_KEYS`, so existing data remains readable; remove the old key only after re-encrypting the data), `--rotate-tls` to rotate TLS, `--rotate-db` for database password rotation, and `--reset-admin` to reset the admin password
- The RSA public key is exposed via `GET /api/v1/auth/public-key` (public key only, safe to expose). After rotation, verify the endpoint is reachable and rebuild old clients that rely on the embedded fallback key

### Key Storage Isolation

| Layer | Config key | Key environment variable |
|----|--------|-------------|
| Transport encryption | `config/encryption.php` → `key` | `ENCRYPTION_KEY` |
| Storage encryption | `config/encryptable.php` → `key` | `ENCRYPTABLE_KEY` |
| ID obfuscation | `config/hashids.php` → `connections.main.salt` | `HASHIDS_SALT` |
| JWT signing | `config/plugin/erikwang2013/jwt/jwt` | `JWT_SECRET_KEY` |

### Backup and Log Retention

The production `backup` service uses a dedicated least-privilege MySQL user, `backup_reader` (`SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES` plus `DELETE` on `erik_operation_log`), and never holds the root password. It runs `mysqldump --single-transaction --no-tablespaces` daily and archives `deploy/data/upload` as `upload_<timestamp>.tar.gz`; both are kept for 30 days. It also deletes operation logs older than 180 days daily (at most 10,000 rows per run, failures never block backups).

The application also runs a non-listening `log-cleanup` webman process (`count=1`): it performs a best-effort cleanup on startup and then daily deletes `operation_log` rows older than 180 days in batches of 10,000, up to 10 batches (100,000 rows) per run, yielding database resources between batches; failures are logged without affecting service. It and the backup-service cleanup are fallbacks for each other.

Backups live on the same host/disk as the database, so they must be copied offsite to avoid losing data and backups together in a single-machine failure. `deploy/offsite-sync.sh` reads `OFFSITE_TARGET` from `deploy/.env` and supports rsync (`user@host:/path/`) and rclone (`rclone:remote:path`); it refuses to run when the target is unset or the backup directory is empty, excludes in-progress temp files, and is scheduled by host cron — no container calls it automatically.

---

## 10. security.txt (RFC 9116)

The system serves an RFC 9116-compliant security contact information endpoint at `/.well-known/security.txt`, making it easy for security researchers to find a reporting channel when they discover vulnerabilities.

**Access**:

```
GET /.well-known/security.txt
```

**Response content**:

```text
Contact: mailto:security@erik.xyz
Expires: 2027-05-20T00:00:00.000Z
Preferred-Languages: zh, en
Canonical: https://erik.xyz/.well-known/security.txt
Policy: https://erik.xyz/security-policy
```

**Field descriptions**:

| Field | Description |
|------|------|
| Contact | Contact for reporting security vulnerabilities |
| Expires | File expiry date; must be updated periodically |
| Preferred-Languages | Preferred communication languages |
| Canonical | Canonical URL of this file |
| Policy | Link to security policy / vulnerability disclosure policy |

This endpoint is not subject to middleware such as rate limiting or authentication; anyone can access it directly.

---

## 11. Nginx Security Configuration

The project provides `docs/nginx-security.conf` as a security hardening reference config for the production Nginx reverse proxy.

**Included security measures**:

| Config item | Purpose |
|--------|------|
| `server_tokens off` | Hides the Nginx version number |
| `client_max_body_size 10m` | Limits request body size, coordinated with SecurityMiddleware (erikwang2013/security-php) |
| `limit_req_zone` | Request rate limiting at the Nginx layer |
| `limit_conn_zone` | Concurrent connection limit |
| `add_header` security headers | Appends security headers such as X-XSS-Protection at the Nginx layer |
| Static asset headers | Repeats `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` and `Cache-Control` inside the assets locations (an `add_header` in a location replaces inherited headers) |
| Static page CSP | Each of `/open-admin/`, `/open-admin/en/` and `/apidoc/` gets its own CSP in its location: `default-src 'self'`, inline scripts allowed (theme bootstrap and JSON-LD), the site additionally allows `https://busuanzi.ibruce.info`, `frame-ancestors 'none'`, `form-action 'self'`; those locations also repeat the security headers |
| `if ($request_method)` | Rejects non-standard HTTP methods at the Nginx layer |
| SSL/TLS configuration | Modern TLS 1.2/1.3 configuration, weak cipher suites disabled |
| Hiding backend headers | `proxy_hide_header` removes sensitive headers such as the webman version |

**Usage**: merge the config from `docs/nginx-security.conf` into your Nginx server block, adjusting for your actual domain and certificate paths.

The single-machine production stack uses `deploy/nginx/default.conf`: port 80 redirects everything except `/.well-known/acme-challenge/` to HTTPS, and the certificate is read from `deploy/secrets/tls/fullchain.pem` and `privkey.pem`. Replace those two files with real-domain certificates; existing certificates are not overwritten unless `--rotate-tls` is used. `Strict-Transport-Security` (HSTS) is commented out by default: with a self-signed certificate or an unconfirmed domain it would pin browsers to the wrong host, so enable it after a real-domain certificate is configured. Nginx/MySQL logs go to stdout/stderr and are rotated by Docker at `10m × 3`, so no unbounded host log files are created. Both configs are validated with `nginx -t` in CI.

---

## 12. Threat Model

### 12.1 Mitigated Threats

| Threat type | Attack vector | Defense layers |
|----------|---------|---------|
| HTTP method abuse | TRACE/TRACK XST attacks, CONNECT tunnel proxies, WebDAV method probing | SecurityMiddleware http_method detector, 405 method whitelist |
| Targeted brute force | Repeated password attempts against a specific user | Account lockout (5 failures lock for 15 min) + RateLimit (login 10/min) + Captcha |
| Brute force | Distributed IPs repeatedly trying username/password | RateLimit (login 10/min) + Captcha |
| XSS cross-site scripting | `<script>`, onerror, javascript: | SecurityMiddleware (erikwang2013/security-php) (5 modes) + X-XSS-Protection response header + CSP |
| SQL injection | UNION SELECT, OR 1=1, comment bypass | SecurityMiddleware (erikwang2013/security-php) (6 modes) + Eloquent ORM parameterized queries |
| CSRF cross-site request forgery | Malicious websites forging requests | SecurityMiddleware (erikwang2013/security-php) Origin/Referer validation |
| Path traversal | `../../etc/passwd` | SecurityMiddleware (erikwang2013/security-php) path traversal patterns + UploadController extension whitelist |
| Command injection | `;ls`, `` `whoami` ``, `$(cat ...)` | SecurityMiddleware (erikwang2013/security-php) (4 modes) |
| Session hijacking | Stealing the JWT token | Short-lived JWT (2h) + blacklist logout + full session revocation on password change/disable/delete + password re-confirmation for sensitive operations |
| ID enumeration | Enumerating numeric IDs to guess data volume | Hashids obfuscation to random strings |
| Data leakage | DB dump / man-in-the-middle / log leakage | Three-layer encryption/masking + OperationLog sensitive-field and PII filtering |
| DoS attacks | Oversized request bodies / high-frequency requests / zip bombs / wide sheets | 10MB request body limit + RateLimit 60/min + IP blacklist + import 5MB/2,000 rows/32,000 cells/ZIP 8MB precheck + 5,000-row export cap |
| Privilege escalation | Low-privilege users accessing admin endpoints / assigning high-permission roles / managing high-permission users | RBAC method.path authorization + grant and target-management boundaries (including disabled roles) + non-super-admins cannot assign or act on super admins |
| Excel formula injection | Values in cells such as usernames starting with `=`/`+`/`-`/`@` | Exports always write `TYPE_STRING` text |
| File upload attacks | shell.php.png double extension | SecurityMiddleware (erikwang2013/security-php) malicious file detection |

### 12.2 Known Limitations

| Limitation | Impact | Mitigation |
|------|---------|---------|
| CSRF protection works only for browsers | Non-browser clients (curl, Postman, mobile apps) can skip Origin/Referer checks | Non-browser clients are naturally immune to CSRF; rely on JWT authentication instead of cookies |
| `/api/` and `/admin/` fail closed (503) when Redis is unavailable | The admin UI and API are unavailable while Redis is down | Non-API paths such as `/health` and `/metrics` pass through; monitor and alert on Redis and restore it quickly |
| 60-second refresh token grace period | An old refresh_token replayed within 60 seconds of rotation returns the cached new pair | The old token is blacklisted and the cache lives only 60 seconds; clients refresh serially and HarmonyOS uses single-flight |
| No standalone WAF engine | Regex-based detection, not a dedicated WAF rule engine | Recommended: Nginx ModSecurity or Cloudflare WAF in front in production |
| Stateless JWT cannot be actively invalidated | Tokens cannot be revoked server-side before expiry (except via blacklist) | Blacklist + password-change watermark + short 2h TTL narrows the risk window |
| No special rate limit for admin endpoints | Admin endpoints share the 60/min default limit with normal endpoints | Admin operation frequency is naturally low; no distinction needed for now |
| PCRE backtracking limit | The package has a built-in 1,000,000 backtracking cap with finally-based recovery; extremely complex inputs still pose a performance risk | Request body size limit (10MB) as a fallback |
| Confirmation throttling depends on Redis | When Redis is unavailable the failure counter is skipped, but password verification still runs | Only affects password-guessing rate limiting, not password correctness; session revocation for sensitive writes fails closed separately |
| Sensitive writes depend on Redis revocation | When Redis is unavailable, password changes, disable/delete and similar writes abort before the database write and return 503 | The caller can retry; the database can never change while old sessions remain valid |
| Import depends on the Redis queue | When Redis is unavailable import returns 503/500 and never runs without the lock | Monitor and alert on Redis; retry the import after recovery, and failed enqueues clean up the stored file |
| PHP ≥ 8.4 bcrypt default cost change | Since 8.4, the default `PASSWORD_BCRYPT` cost rises from 10 to 12; relying on the default makes new hashes slower and reintroduces a timing difference against the cost-10 dummy hash | Every `password_hash` call pins `['cost' => 10]` explicitly (identical behaviour across 8.0–8.6); the dummy hash is also cost 10, so timing and import duration do not vary by PHP version |
| Permission cache version depends on Redis | If incrementing `perm_version` fails, old-version cache entries may still be read | Authorization falls back to database queries when Redis is unavailable; old entries expire within 60 seconds, so wait one TTL after sensitive permission changes |
| PHP 8.0 EOL dependencies | PHP 8.0 resolves to end-of-life dependencies (webman-framework 1.6 / Laravel 9 / Symfony 6.0) with unfixed advisories; `composer.json` disables `audit.block-insecure` to allow stable releases (avoiding dev branches) | Prefer PHP 8.2+ for new deployments; `composer audit` still lists advisories; the affected Symfony components (sessions, UriSigner, trusted proxies) are not used by this project |
| Some security detectors run in log mode | `dns_rebinding` and `csrf_origin` log without blocking (blocking would reject default localhost deployments and cross-origin Flutter Web) | On a public domain set `dns_rebinding` back to `block` in `config/security.php`; list cross-origin frontends in `csrf_origin.allowed_origins` before switching `csrf_origin` to `block` |
