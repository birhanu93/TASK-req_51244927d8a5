## API Specification

Version: `v1`  
Style: REST-style JSON, offline-friendly payloads, LAN-local deployment  
Auth: Session cookie + CSRF for browser flows; optional token for internal system integrations

## 1) Common conventions

### Headers

- `X-Trace-Id` (optional on request, always present on response)
- `X-Tenant-Id` (required for multi-tenant internal/admin contexts; otherwise resolved from session)
- `Content-Type: application/json`

### Response envelope

```json
{
  "data": {},
  "meta": {
    "trace_id": "trc_01H...",
    "version": "v1",
    "server_time": "2026-04-17T12:00:00Z"
  },
  "error": null
}
```

Error envelope:

```json
{
  "data": null,
  "meta": {
    "trace_id": "trc_01H...",
    "version": "v1"
  },
  "error": {
    "code": "INTENT_LIMIT_REACHED",
    "message": "Maximum active intents reached.",
    "details": {
      "limit": 20
    }
  }
}
```

### Pagination

- Query params: `page`, `per_page` (max 100)
- Cursor variant allowed for high-churn feeds: `cursor`, `limit`

### Offline-friendly payload rules

- Every entity includes `id`, `updated_at`, and optional `sync_version`.
- List endpoints return deterministic sort order and `last_sync_token`.
- Client may send `If-Modified-Since`/`If-None-Match` where supported.

## 2) Authentication and account security

### POST `/api/v1/auth/register`

Create local account (username/password only).

Request:

```json
{
  "username": "alice",
  "password": "S3cure!Passw0rd",
  "password_confirmation": "S3cure!Passw0rd"
}
```

Validation:

- `username`: required, 3-64 chars, unique per tenant.
- `password`: min 12 chars; must include upper, lower, number, special.

Errors:

- `VALIDATION_ERROR`
- `USERNAME_TAKEN`

### POST `/api/v1/auth/login`

Request:

```json
{
  "username": "alice",
  "password": "S3cure!Passw0rd",
  "totp_code": "123456"
}
```

Behavior:

- Increments failed attempts on invalid credentials.
- Locks account for 15 minutes after 5 failed attempts (`ACCOUNT_LOCKED`).
- If 2FA enabled and code missing/invalid -> `TWO_FACTOR_REQUIRED` / `TWO_FACTOR_INVALID`.

### POST `/api/v1/auth/logout`

Revokes current session.

### GET `/api/v1/auth/sessions`

Lists active sessions/devices for current user.

### DELETE `/api/v1/auth/sessions/{session_id}`

Revokes specified session.

### POST `/api/v1/auth/2fa/totp/enable`

Returns encrypted-seed-derived provisioning payload for offline authenticator setup (local QR generation optional).

### POST `/api/v1/auth/2fa/recovery-codes/regenerate`

Generates admin-visible one-time codes; stored hashed.

### Idle timeout

- Server invalidates sessions after 30 minutes inactivity.
- Expired requests return `SESSION_EXPIRED`.

## 3) Projects, favorites, follows

### GET `/api/v1/projects`

Query:

- `q`, `category`, `status`, `sort`, `page`, `per_page`

Response item:

```json
{
  "id": "prj_123",
  "title": "Regional Logistics Optimization",
  "category": "operations",
  "status": "open",
  "favorited": true,
  "followed": false,
  "active_intent_status": "in_review",
  "updated_at": "2026-04-17T11:00:00Z"
}
```

### GET `/api/v1/projects/{project_id}`

Returns detail view plus recommendation explanation if requested and authorized.

### POST `/api/v1/projects/{project_id}/favorite`
### DELETE `/api/v1/projects/{project_id}/favorite`
### POST `/api/v1/projects/{project_id}/follow`
### DELETE `/api/v1/projects/{project_id}/follow`

## 4) Intents

### POST `/api/v1/projects/{project_id}/intents`

Creates intent for current user.

Request:

```json
{
  "note": "Interested in leading implementation."
}
```

Validation and policy checks:

- Must not be blocked/blacklisted with project counterparties.
- Must not have existing active intent for same project.
- Active intents for user must be < 20.
- If prior withdrawn intent exists, current time must be >= `cooldown_until`.

Status on create: `submitted`.

Errors:

- `INTENT_ALREADY_ACTIVE`
- `INTENT_LIMIT_REACHED`
- `INTENT_COOLDOWN_ACTIVE`
- `BLOCKED_COUNTERPARTY`
- `BLACKLISTED`
- `FORBIDDEN`

### GET `/api/v1/intents`

Query:

- `status`, `mine=true|false`, `project_id`, `page`, `per_page`

### GET `/api/v1/intents/{intent_id}`

Returns intent details, permitted actions, and message summary.

### PATCH `/api/v1/intents/{intent_id}/status`

Roles: `editor`, `author`, `admin` (policy scoped to project/tenant).

Request:

```json
{
  "status": "accepted",
  "outcome_note": "Strong fit for timeline."
}
```

Allowed transitions:

- `submitted -> in_review | closed`
- `in_review -> accepted | waitlisted | closed`
- `waitlisted -> accepted | closed`
- `accepted -> closed` (administrative closure)

### POST `/api/v1/intents/{intent_id}/withdraw`

Role: requester user.  
Effect: sets withdrawn state and `cooldown_until = now + 30 days`.

## 5) Intent messaging (bilateral with receipts)

### GET `/api/v1/intents/{intent_id}/messages`

Returns ordered thread if caller is authorized participant and not blocked.

### POST `/api/v1/intents/{intent_id}/messages`

Request:

```json
{
  "body": "Can we discuss expected deliverables?"
}
```

Behavior:

- Creates message with `sent_at`.
- Delivery and read receipt fields updated via participant fetch/open actions.

Errors:

- `MESSAGE_FORBIDDEN_BLOCKED`
- `MESSAGE_FORBIDDEN_NOT_PARTICIPANT`

### POST `/api/v1/intents/{intent_id}/messages/{message_id}/read`

Marks `read_at` for current recipient.

## 6) Blocking and blacklisting

### POST `/api/v1/users/{user_id}/block`
### DELETE `/api/v1/users/{user_id}/block`

Blocks/unblocks direct interaction with target user in tenant.

### GET `/api/v1/admin/blacklist`
### POST `/api/v1/admin/blacklist`
### DELETE `/api/v1/admin/blacklist/{entry_id}`

Admin-only global restrictions.

## 7) Editor/Author queues

### GET `/api/v1/queues/intents`

Query:

- `assigned_to_me`
- `status in [submitted,in_review,waitlisted]`
- `sort=oldest|newest|sla_risk`

Response includes:

- intent summary
- elapsed handling time
- blocker flags (e.g., blocked participant)

## 8) Admin dashboards and exports

### GET `/api/v1/admin/kpi/weekly`

Metrics:

- `weekly_project_volume`
- `claim_rate`
- `avg_handling_time_seconds`
- optionally segmentation by category/tenant

### POST `/api/v1/admin/reports/export`

Request:

```json
{
  "report_type": "kpi_weekly",
  "format": "xlsx",
  "from": "2026-01-01",
  "to": "2026-03-31"
}
```

Validation:

- `format` in `csv|xlsx`.
- bounded date range (max 18 months per export request).

Response:

```json
{
  "data": {
    "export_id": "exp_456",
    "status": "queued"
  },
  "meta": {
    "trace_id": "trc_..."
  },
  "error": null
}
```

### GET `/api/v1/admin/reports/export/{export_id}`

Returns status and local download path token when ready.

## 9) Recommendation and explainability

### GET `/api/v1/recommendations/projects`

Query:

- `limit` (max 50), `context` (optional filters)

Behavior:

- Runs two-stage recall + ranking when tenant enabled.
- Applies dedup and exposure cap: max 3 impressions/project/day/user.
- On degradation toggle, returns popularity/rules fallback list.

Response item:

```json
{
  "project_id": "prj_123",
  "score": 0.81,
  "reasons": [
    { "feature": "category_match", "weight": 0.45 },
    { "feature": "recency", "weight": 0.30 },
    { "feature": "popularity", "weight": 0.25 }
  ],
  "served_by": "ranker_v1"
}
```

### POST `/api/v1/recommendations/feedback`

Request:

```json
{
  "project_id": "prj_123",
  "event_type": "favorite",
  "event_time": "2026-04-17T11:30:00Z"
}
```

Validation:

- `event_type` in `impression|click|favorite|intent_submitted`.

## 10) Ingestion and data quality pipeline

### POST `/api/v1/admin/ingestion/runs`

Triggers ingestion run.

Request:

```json
{
  "source_type": "csv",
  "source_ref": "uploads/behavior_2026_04_17.csv",
  "options": {
    "dedup": true,
    "impute_numeric": true,
    "flag_outliers": true
  }
}
```

Supported sources:

- `csv` upload artifact
- approved internal DB connector
- approved internal API endpoint

Pipeline contract:

- Dedup via content fingerprint.
- Drop rows missing required identifiers.
- Median imputation by category for non-critical numeric fields.
- Outlier flagging with z-score > 3.
- Time decay with half-life 14 days.
- Persist immutable data version; retain for 18 months.

### GET `/api/v1/admin/ingestion/runs/{run_id}`

Returns counts (input, dropped, deduped, imputed, flagged), version id, and quality summary.

## 11) Observability and resilience controls

### GET `/api/v1/admin/health`

Returns:

- DB latency and status
- queue depth and latency
- recent error-rate window

### GET `/api/v1/admin/metrics`

Returns local aggregated metrics for dashboarding.

### POST `/api/v1/admin/degradation-toggle`

Request:

```json
{
  "enabled": true,
  "reason": "Queue latency drill"
}
```

Effect:

- Switches recommendation service to popularity/rules fallback mode.
- Writes audit log entry with actor, trace id, and diff.

### POST `/api/v1/admin/chaos-drills`

Request:

```json
{
  "type": "queue_pause",
  "duration_seconds": 120
}
```

Validation:

- `type` in `queue_pause|latency_injection`
- bounded duration and admin role required.

## 12) Authorization matrix (RBAC)

- `user`: browse projects, create/withdraw intents, message on own intents, favorites/follows, block users.
- `author`: all user privileges plus project-side intent triage for owned projects.
- `editor`: triage across assigned/scope-approved projects.
- `admin`: tenant/system controls, blacklist, dashboard, exports, ingestion, observability toggles, config/audit access.

All operations also require policy-level checks on tenant scope, project ownership/assignment, and blocklist/blacklist constraints.

## 13) Error model

Standard error codes (non-exhaustive):

- `VALIDATION_ERROR` (422)
- `UNAUTHENTICATED` (401)
- `FORBIDDEN` (403)
- `NOT_FOUND` (404)
- `CONFLICT` (409)
- `RATE_LIMITED` (429)
- `ACCOUNT_LOCKED` (423)
- `SESSION_EXPIRED` (401)
- `INTENT_ALREADY_ACTIVE` (409)
- `INTENT_LIMIT_REACHED` (409)
- `INTENT_COOLDOWN_ACTIVE` (409)
- `BLOCKED_COUNTERPARTY` (403)
- `BLACKLISTED` (403)
- `MESSAGE_FORBIDDEN_BLOCKED` (403)
- `INGESTION_SOURCE_NOT_APPROVED` (403)

## 14) Versioning strategy

- URI versioning: `/api/v1/...`.
- Backward-compatible additions allowed within major version.
- Breaking changes require `/api/v2`.
- Response `meta.version` always included.
