## Overview

DealFlow Insight Hub is an offline-capable, LAN-deployable opportunity management and personalization platform built with Laravel backend services and a Livewire web UI. It supports project discovery, intent submission and lifecycle management, bilateral intent messaging, role-based triage workflows, and local analytics/reporting. All application processing, persistence, observability, and security controls run locally without reliance on internet services.

## Goals and non-goals

### Goals

- Provide responsive, form-centric UX without page reloads using Livewire.
- Enforce business constraints on intents:
  - One active intent per project per user.
  - Maximum 20 active intents per user.
  - 30-day cooldown after withdrawal before re-submitting to same project.
- Support statuses with immediate feedback: Submitted, In Review, Accepted, Waitlisted, Closed.
- Enable bilateral messaging on intents with delivery/read receipts.
- Support blocklists:
  - User-level blocking between counterparties.
  - System-level blacklists managed by administrators.
- Implement secure local auth with strong passwords, lockouts, optional offline TOTP/recovery codes, session/device controls, and idle timeout.
- Provide queue-style triage screens for Editors/Authors and KPI dashboards for Administrators.
- Support local report export to CSV/Excel.
- Run local ingestion/cleansing/versioning pipelines for user-product-behavior data.
- Offer per-tenant recommendation enablement with recall+ranking, exposure caps, deduplication, explainability, and fallback degradation mode.

### Non-goals

- No cloud-based dependencies (email/SMS verifications, hosted observability, external model serving).
- No public internet integrations required for runtime operation.
- No realtime sockets required; near-realtime behavior is achieved through Livewire polling/events and local queues.

## Architecture

### High-level components

1. Web UI (Livewire + Blade)
   - Project browse/search/filter views.
   - Intent submission/details/messaging pages.
   - Favorites/follow controls.
   - Role-specific workspaces (member, editor/author queues, admin dashboard).

2. Laravel API Layer (REST-style, JSON offline-friendly payloads)
   - Auth/session/device and 2FA handlers.
   - Project, intent, message, follow/favorite endpoints.
   - Recommendation endpoints and explainability payloads.
   - Dashboard and report export endpoints.
   - Ingestion run management endpoints.

3. Domain Services
   - Intent policy engine (limits, cooldown, blocklist checks).
   - Messaging service with delivery/read state transitions.
   - Recommendation service (candidate recall -> ranking -> post-filters/exposure caps).
   - Data quality pipeline service (dedup, imputation, outlier tagging, decay weighting).
   - Observability service (trace propagation, metrics aggregation, health checks, alerts).

4. Job Queue / Scheduler
   - Scheduled ingestion jobs.
   - Analytics snapshot jobs.
   - Export generation jobs.
   - Controlled chaos drill jobs.

5. PostgreSQL
   - System of record for users, projects, intents, messages, audit trails, recommendation telemetry, and analytics snapshots.

### Deployment shape

- Single secured LAN deployment per installation.
- Multi-tenant logical isolation in shared database via `tenant_id` scoping and authorization policies.
- Laravel queue worker(s) and scheduler run locally as system services.

## Data model

Core tables (abbreviated):

1. `tenants`
   - `id`, `name`, `recommendations_enabled`, `created_at`, `updated_at`.

2. `users`
   - `id`, `tenant_id`, `username` (unique per tenant), `password_hash`, `password_algo`, `status`, `failed_login_count`, `locked_until`, `last_login_at`, `created_at`, `updated_at`.

3. `roles`, `user_roles`
   - Roles: `admin`, `editor`, `author`, `user`.

4. `user_devices` / `sessions`
   - Device fingerprint, issued-at, last-activity-at, revoked-at, metadata.

5. `two_factor_methods`
   - `user_id`, `type` (`totp`, `recovery_code`), encrypted secret for TOTP seed, hashed recovery codes, enabled flag.

6. `projects`
   - `id`, `tenant_id`, `author_user_id`, `title`, `description`, `category`, `status`, `visibility`, timestamps.

7. `intents`
   - `id`, `tenant_id`, `project_id`, `requester_user_id`, `status`, `submitted_at`, `in_review_at`, `resolved_at`, `withdrawn_at`, `cooldown_until`, `handled_by_user_id`, `handling_duration_seconds`.
   - Unique constraint for active state:
     - partial unique index on (`project_id`, `requester_user_id`) where `status in ('submitted','in_review','waitlisted','accepted')`.

8. `intent_messages`
   - `id`, `tenant_id`, `intent_id`, `sender_user_id`, `body_encrypted`, `sent_at`, `delivered_at`, `read_at`.

9. `favorites`, `follows`
   - User-to-project relationships with timestamps.

10. `user_blocks`
   - `blocker_user_id`, `blocked_user_id`, tenant scope; symmetric checks enforced in policies.

11. `system_blacklists`
   - Admin-managed restrictions for users/entities with reason and active window.

12. `ingestion_sources`, `ingestion_runs`, `ingestion_records`
   - Source type (`csv`, `internal_db`, `internal_api`), version id, fingerprint, quality flags, run metrics.

13. `analytics_snapshots`
   - KPI aggregates by tenant/date/week (project volume, claim rate, handling time, etc.).

14. `recommendation_events` and `recommendation_impressions`
   - Captures candidate/rank traces, exposure counters, feedback actions.

15. `audit_logs`
   - Actor, action, entity, before/after (masked where required), trace id, timestamp.

16. `config_changes`
   - Config key, old/new values (masked), actor, trace id, approved_at.

## Core flows

1. Member project exploration and intent submission
   - Member requests project listing.
   - System returns project cards plus per-user flags (`favorited`, `followed`, `active_intent_status`).
   - On submit intent, policy engine validates:
     - role and tenant authorization,
     - blocklist/blacklist rules,
     - no existing active intent for project/user,
     - active intent count < 20,
     - cooldown elapsed for withdrawn case.
   - Intent is persisted with status `submitted`; UI updates immediately.

2. Intent lifecycle triage (Editor/Author)
   - Queue view shows `submitted` and `in_review` intents with SLA timers.
   - Reviewer transitions status to `in_review`, `accepted`, `waitlisted`, or `closed`.
   - Handling metrics update on each transition.

3. Bilateral messaging with receipts
   - Participants: intent requester and authorized project-side counterpart (author/editor/admin).
   - On send: `sent_at` set; delivery/read updates are recorded asynchronously.
   - If user block or blacklist applies, message send/read APIs deny access.

4. Withdraw and cooldown
   - Member withdraws intent.
   - System marks status and sets `cooldown_until = withdrawn_at + 30 days`.
   - Re-submission before cooldown is rejected with deterministic error code.

5. Recommendations and feedback loop
   - Candidate recall fetches eligible projects.
   - Ranker computes score (category, recency, popularity, behavior signals).
   - Exposure cap filter enforces <= 3 impressions/project/day/user.
   - Feedback events (click/favorite/intent) update local feature stores in near-realtime.
   - Explainability payload provides top weight contributions.

6. Ingestion pipeline
   - Scheduled or manual trigger by admin.
   - Parse source, compute fingerprints, dedup records.
   - Drop rows missing required identifiers.
   - Impute non-critical numerics with per-category median.
   - Flag outliers where z-score > 3.
   - Apply time-decay weights with 14-day half-life.
   - Persist versioned run metadata and artifacts with 18-month retention.

7. Degradation mode
   - Admin toggles one-click degradation flag.
   - Recommendation service bypasses ML-style ranking and serves popularity/rules-based fallback.

## Security and privacy considerations

- RBAC enforced via Laravel gates/policies on every protected operation.
- Password policy:
  - Minimum length 12.
  - Complexity checks for upper/lower/number/special categories.
- Account lockout: 5 failed attempts -> 15-minute lock.
- Idle session timeout: 30 minutes inactivity.
- Device/session management allows listing and revoking active sessions.
- Optional 2FA:
  - Offline TOTP (secret encrypted at application layer).
  - Admin-issued one-time recovery codes (stored hashed).
- Encryption and secrets:
  - Passwords hashed with salted adaptive algorithm (Argon2id/bcrypt per policy).
  - Sensitive application secrets encrypted at rest.
  - Admin UIs mask sensitive fields by default.
- Blocklist and blacklist checks enforced in both list/detail and messaging endpoints.
- Full audit logging for config changes, auth/security events, and administrative actions.

## Performance and scalability constraints

- Local-first performance targets:
  - Project browsing and intent transitions should be sub-second for typical LAN loads.
  - Messaging updates near-realtime via Livewire polling/events.
- DB indexes on:
  - `intents(project_id, requester_user_id, status)`,
  - `intents(tenant_id, status, submitted_at)`,
  - `intent_messages(intent_id, sent_at)`,
  - recommendation exposure counters by `(user_id, project_id, date)`.
- Bounded exposure checks optimized with daily aggregate table.
- Scheduled analytics snapshots reduce dashboard query load.

## Reliability and failure handling

- Trace ID assigned at request/job ingress and propagated through logs and DB audit rows.
- Health checks validate:
  - DB connectivity/latency.
  - Queue depth and queue latency.
- Alert rules (local) include:
  - error rate > 2% over rolling 10 minutes,
  - queue latency threshold breach,
  - failed ingestion run threshold.
- Retry policies for transient job failures with dead-letter handling.
- Chaos drills:
  - controlled queue pause,
  - controlled latency injection.
- Graceful degradation toggle ensures recommendations remain available via fallback logic.

## Observability and analytics

- Structured logs with fields:
  - `trace_id`, `tenant_id`, `user_id`, `route`, `status_code`, `latency_ms`, `job_name`, `error_code`.
- Local metrics aggregator stores counter/gauge/histogram snapshots in PostgreSQL.
- Dashboards:
  - weekly project volume,
  - claim rate (intents resulting in accepted/waitlisted by definition),
  - average handling time,
  - ingestion quality indicators.
- Export pipeline supports CSV and Excel files generated locally for offline sharing.

## Deployment/runtime assumptions

- Runtime stack:
  - Laravel app server, local queue worker, local scheduler.
  - PostgreSQL in same LAN segment.
- No external email/SMS provider dependencies in offline mode.
- Internal integrations allowed only via LAN-approved CSV, internal DB, or internal API endpoints.
- Tenant isolation is logical (policy and query scoping) rather than separate physical databases by default.
