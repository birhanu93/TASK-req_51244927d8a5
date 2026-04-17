# DealFlow Insight Hub

**Project type: fullstack** (Laravel 13 + Livewire 4 + Tailwind/Vite, with a
first-party REST API). A Livewire-rendered web UI and a bearer-token REST
surface sit on top of a single Laravel backend; both share the same
services, policies, and audit trail.

**Database posture:** **PostgreSQL 15+ is the canonical system-of-record for
production and offline deployments**, with tenant FKs and the
`(id, tenant_id)` composite uniques fully enforced at the DB layer. The
Docker stack below pins Postgres 15.

## Start the stack

All runtimes (PHP 8.3, Composer, Node 20, Postgres 15) ship inside the
Docker images. Nothing is installed on the host — do **not** run
`composer install`, `npm install`, or `php artisan` locally.

```bash
docker-compose up
```

That command:

1. Builds the `dealflow-insight-hub:dev` image (PHP 8.3 CLI + Node 20).
2. Starts the Postgres 15 service, waits for it to become healthy, then
   runs `artisan migrate --force` and `artisan db:seed --force` inside the
   `app` container.
3. Starts `app` (`artisan serve` on **http://localhost:8000**), `queue`
   (`queue:work`), `scheduler` (`schedule:work`), and `vite`
   (`npm run dev` on **http://localhost:5173** for HMR).

Tail the logs (`docker-compose logs -f app`) to watch the seeder land the
default tenant, users, and sample projects.

To tear everything down including the database volume:

```bash
docker-compose down -v
```

## Access — web and API

### Web UI

- Open **http://localhost:8000** in a browser — you are redirected to
  `/login`.
- Sign in with one of the seeded accounts below. After login you land on
  `/dashboard`; the left-hand nav exposes the role-appropriate pages
  (`/projects`, `/intents`, `/favorites`, `/queue`, `/admin`).
- 2FA (TOTP) is optional per account; if the signed-in user has
  `totp_secret` set, the web flow routes through `/2fa` before the
  dashboard loads.

### REST API

- Base URL: `http://localhost:8000/api`.
- Every authenticated endpoint needs an `Authorization: Bearer <token>`
  header. Obtain a token with `POST /api/auth/token` (see below).
- The full route table is enumerated under **REST endpoints**.

### Seed accounts (default tenant)

Rotate after first login in any real environment. These are for local
verification only.

| email                          | role   | password                |
| ------------------------------ | ------ | ----------------------- |
| `admin@dealflow.local`         | admin  | `Admin!Password#2026`   |
| `editor@dealflow.local`        | editor | `Editor!Password#2026`  |
| `author@dealflow.local`        | author | `Author!Password#2026`  |
| `member@dealflow.local`        | user   | `Member!Password#2026`  |

**Role matrix (short version):**

- `admin` — full access to `/admin` (dashboard, users, imports, reports),
  can blacklist, set roles, toggle active, manage recovery codes.
- `editor` — full `/queue` access across all projects + project CRUD.
- `author` — `/queue` restricted to owned projects; can CRUD own projects.
- `user` (member) — browse/favorite/follow projects, submit intents,
  thread messages, block counterparties.

Password policy (enforced on every surface): **≥12 characters with at
least one uppercase, one lowercase, one digit, and one symbol**.

## Verify the running stack (deterministic)

Run these against the Docker stack started above — they hit both the API
and the web UI, so the fullstack flow is covered end-to-end.

### 1) API health

```bash
curl -s http://localhost:8000/api/health | jq
# → { "status": "ok", "checks": { "db": {"ok": true, ...}, "queue": {"ok": true, ...} }, ... }
```

### 2) Obtain an API token (member account)

```bash
curl -s http://localhost:8000/api/auth/token \
    -H 'Content-Type: application/json' \
    -d '{"identifier":"member@dealflow.local","password":"Member!Password#2026"}' | jq
```

Copy the `.token` value out — below we refer to it as `$TOKEN`.

### 3) Hit a protected endpoint

```bash
curl -s http://localhost:8000/api/projects \
    -H "Authorization: Bearer $TOKEN" | jq '.data | length'
# → a positive integer (seeded sample projects)
```

### 4) Revoke the token and confirm it dies

```bash
curl -s -X POST http://localhost:8000/api/auth/revoke \
    -H "Authorization: Bearer $TOKEN" | jq
# → { "status": "ok" }

curl -s -o /dev/null -w '%{http_code}\n' \
    http://localhost:8000/api/projects -H "Authorization: Bearer $TOKEN"
# → 401
```

### 5) Web UI smoke

1. Open http://localhost:8000 — expect a redirect to `/login`.
2. Sign in as `admin@dealflow.local` (password above) — expect a redirect
   to `/dashboard` rendering project/intent counts.
3. Visit `/projects` — expect a list of seeded projects.
4. Visit `/admin` — expect the admin dashboard with weekly project volume,
   claim rate, and feature-toggle switches.
5. Sign out via the top-right menu — the session is invalidated and
   `/dashboard` then redirects back to `/login`.

If **any** of the five steps above fail, the deployment is not valid.

## Run the tests

Tests run **inside Docker** so the host stays clean. The single entry
point is `run_tests.sh` at the repo root:

```bash
./run_tests.sh              # backend PHPUnit + frontend Vitest
./run_tests.sh backend      # PHPUnit only
./run_tests.sh frontend     # Vitest only
```

What runs:

- **Backend** — `php artisan test`. Real HTTP route tests (no mocks) cover
  every REST endpoint listed below, plus Livewire component tests that
  exercise the web UI through the shared backend services.
- **Frontend** — `npm run test` (Vitest + jsdom) against
  `resources/js/**`. Covers `api-client.js`, `form-validator.js`, and
  `intent-status.js` as real modules, plus the `app.js` entry wiring.

Both runners execute against an ephemeral Postgres 15 instance that the
script boots, migrates, and tears down automatically. See
`docker-compose.test.yml` for the test-only overlay.

## What is implemented

### Members
- Browse / favorite / follow projects; search + category filter; "recommended
  for me" toggle with explainability panel.
- Submit interest intents with enforced limits: **1 active per project**,
  **20 active per user**, **30-day cooldown after withdrawal** — enforced
  inside a DB transaction with a row-lock, backed by a partial unique index.
- Messaging threads on each intent with delivery + read receipts.
- Block counterparties; blocked pairs cannot see or message each other on
  any intent in either direction (enforced at policy and query level).
- Intent lifecycle with status badges: `submitted / in_review / accepted /
  waitlisted / closed / withdrawn`.

### Editors / Authors
- `/queue` triage screen: filter by status / category, start review, record
  outcomes, track handling time.
- Authors see only intents on projects they own; editors/admins see all.

### Admins
- `/admin` dashboard: user/project/intent counts, weekly project-volume trend
  (8 weeks), claim rate, avg handling time, last-10-min error rate.
- `/admin/users`: role assignment, enable/disable, blacklist/unblacklist.
- `/admin/imports`: CSV upload → queue the ETL job.
- CSV + XLSX report exports for intents and projects.
- Feature toggles: **recommender degraded → popularity fallback**,
  **queue pause**, **inject latency** (chaos drills).

### Multi-tenant isolation
- `tenants` table plus `tenant_id` on all domain tables.
- `BelongsToTenant` trait installs a global scope that filters every query
  by the active tenant; `TenantContext` is set by the `tenant` middleware
  from the authenticated user (or `X-Tenant-Id` header for public endpoints).
- Recommender enablement is a per-tenant setting (`tenants.settings.recommender_enabled`).

### Security & account framework
- RBAC with `admin | editor | author | user`, policy-based authorization.
- Local username/email + password sign-up/sign-in (no email/SMS verification — offline).
- Password rules: **≥12 chars with upper, lower, digit, symbol**.
- **30-minute idle session timeout** via middleware.
- **5 failed attempts → 15-minute lockout** — enforced by a single
  `CredentialVerifier` service shared by the web Login component and the
  `POST /api/auth/token` endpoint.
- **Optional TOTP 2FA** (offline) with admin-issued-style recovery codes,
  enforced for both web sessions and API tokens.
- **Effective session revocation**: `ValidateDeviceSession` forces logout
  on any request when the DeviceSession row is flagged `revoked=true`.
- **Central blacklist enforcement**: `EnforceBlacklist` middleware runs in
  both web and api groups.
- Sensitive values encrypted at rest (`totp_secret`, `recovery_codes`).
- Structured request logs are sanitized by `LogSanitizer`.

### REST endpoints

All authenticated endpoints accept bearer tokens issued via
`POST /api/auth/token`.

```
GET    /api/health
POST   /api/auth/token              # exchange credentials (+ OTP) for token
POST   /api/auth/revoke             # revoke the current token
GET    /api/projects
GET    /api/recommendations
GET    /api/intents
POST   /api/intents
GET    /api/intents/{id}
POST   /api/intents/{id}/withdraw
GET    /api/intents/{id}/messages
POST   /api/intents/{id}/messages
GET    /api/favorites
POST   /api/favorites
DELETE /api/favorites/{projectId}
GET    /api/follows
POST   /api/follows
DELETE /api/follows/{projectId}
POST   /api/projects
PUT    /api/projects/{id}
POST   /api/users/{userId}/block
DELETE /api/users/{userId}/block
GET    /api/queue/intents
POST   /api/queue/intents/{id}/advance
POST   /api/admin/blacklist
DELETE /api/admin/blacklist/{userId}
POST   /api/admin/users/{userId}/role
POST   /api/admin/users/{userId}/active
GET    /api/admin/users/{userId}/recovery-codes
POST   /api/admin/users/{userId}/recovery-codes
POST   /api/admin/users/{userId}/recovery-codes/rotate
DELETE /api/admin/users/{userId}/recovery-codes
```

Every authenticated API route goes through `api.auth → blacklist → api.2fa
→ tenant`, so the same authorization constraints that apply to web
requests apply to API callers.

## Layout

- `app/Livewire/...` — UI components (Auth, Projects, Intents, Editor, Admin).
- `app/Http/Controllers/Api/...` — REST controllers for every core workflow.
- `app/Models/...` — Eloquent models with encryption casts and tenant scope.
- `app/Policies/...` — RBAC + blocking.
- `app/Services/Recommender/...` — two-stage ranking.
- `app/Services/Pipeline/...` — ETL + connector implementations.
- `app/Services/Intents/IntentSubmitter.php` — transactional, race-safe intent creation.
- `app/Support/BlacklistGuard.php`, `LogSanitizer.php`, `TenantContext.php` — shared utilities.
- `app/Http/Middleware/...` — Blacklist, Tenant, ValidateDeviceSession, TwoFactor (web + api).
- `app/Services/Observability/...` — metrics + feature toggles.
- `app/Jobs/...` — queued ingestion job.
- `app/Console/Commands/...` — `obs:evaluate-alerts`, `obs:chaos`, `imports:purge`, `ingest:run`.
- `resources/js/...` — browser-side helpers shared by the Livewire templates.
- `routes/web.php`, `routes/api.php`, `routes/console.php` — wiring.
- `Dockerfile`, `docker-compose.yml`, `docker-compose.test.yml`,
  `run_tests.sh` — Docker-first runtime + test harness.
