# Fix Check Re-Evaluation (Scoped to Previously Identified Issues)

## Verdict

- **Overall (scoped) conclusion: Pass**
- Based on static evidence, all previously identified issues are now addressed in code and/or tests.

## Scope Boundary

- This is a **targeted re-check only** for the previously reported issues.
- Static-only review: no runtime execution, no tests run.

## Issue-by-Issue Re-Check

### 1) High — Query-string token auth leakage risk
- **Status:** Resolved
- **What changed:**
  - API auth now enforces bearer header only.
  - Query/body token smuggling is explicitly rejected with `token_not_in_bearer_header`.
- **Evidence:**
  - `app/Http/Middleware/AuthenticateApiToken.php:17`
  - `app/Http/Middleware/AuthenticateApiToken.php:28`
  - `app/Http/Middleware/AuthenticateApiToken.php:55`
  - `tests/Feature/Api/BearerTokenEnforcementTest.php:17`
  - `tests/Feature/Api/BearerTokenEnforcementTest.php:37`

### 2) High — Tenant-scoping inconsistency on audit/feedback/exposure records
- **Status:** Resolved
- **What changed:**
  - `AuditLog`, `RecFeedback`, and `Exposure` are tenant-scoped models.
  - `AuditLog::record()` now stamps tenant using active context/user/subject fallback.
  - Tenant attribution/isolation tests added.
- **Evidence:**
  - `app/Models/AuditLog.php:11`
  - `app/Models/AuditLog.php:24`
  - `app/Models/RecFeedback.php:10`
  - `app/Models/Exposure.php:10`
  - `tests/Feature/TenantAttributionTest.php:30`
  - `tests/Feature/TenantAttributionTest.php:68`
  - `tests/Feature/TenantAttributionTest.php:86`

### 3) High — Recommendation impression-cap not enforced at delivery
- **Status:** Resolved
- **What changed:**
  - Impressions are now recorded when recommendation lists are delivered (API and Livewire recommended mode), not only on click/view.
  - Cap suppression remains enforced by daily exposure counts.
- **Evidence:**
  - `app/Services/Recommender/RecommenderService.php:66`
  - `app/Services/Recommender/RecommenderService.php:184`
  - `app/Http/Controllers/Api/ProjectsApiController.php:28`
  - `app/Livewire/Projects/BrowseProjects.php:74`
  - `tests/Feature/ImpressionCapEnforcementTest.php:24`
  - `tests/Feature/ImpressionCapEnforcementTest.php:43`

### 4) Medium — Recovery codes not admin-issued
- **Status:** Resolved
- **What changed:**
  - Admin-managed recovery-code lifecycle implemented (issue/rotate/revoke/consume).
  - Dedicated `recovery_codes` table added with hashed code storage and lifecycle fields.
  - User 2FA setup no longer self-mints recovery codes.
  - Admin API + tests added, including tenant and role boundaries.
- **Evidence:**
  - `database/migrations/2026_04_01_000000_create_recovery_codes_table.php:19`
  - `app/Services/Auth/RecoveryCodeManager.php:27`
  - `app/Http/Controllers/Api/AdminRecoveryCodesApiController.php:42`
  - `app/Livewire/Auth/TwoFactorSetup.php:50`
  - `app/Livewire/Auth/TwoFactorChallenge.php:30`
  - `tests/Feature/Api/AdminRecoveryCodesTest.php:29`
  - `tests/Feature/Api/AdminRecoveryCodesTest.php:113`

### 5) Medium — Decoupled REST parity gap for core/admin workflows
- **Status:** Resolved (scoped)
- **What changed:**
  - New REST endpoints added for project writes, user blocking, admin user management, and admin recovery-code management.
  - Shared services introduced so Livewire and REST paths use the same business logic (parity/anti-drift).
- **Evidence:**
  - `routes/api.php:44`
  - `routes/api.php:49`
  - `routes/api.php:59`
  - `routes/api.php:63`
  - `app/Http/Controllers/Api/ProjectsWriteApiController.php:12`
  - `app/Services/Projects/ProjectWriter.php:11`
  - `app/Livewire/Projects/ProjectEditor.php:47`
  - `app/Http/Controllers/Api/UserBlockApiController.php:13`
  - `app/Services/UserBlocks/UserBlockService.php:11`
  - `app/Livewire/Intents/IntentThread.php:72`

### 6) Medium — Public health endpoint leaking internal exception text
- **Status:** Resolved
- **What changed:**
  - Health response is sanitized to coarse `ok/degraded` checks and latency only.
  - Exception details are logged server-side and not returned to caller.
- **Evidence:**
  - `app/Http/Controllers/Api/HealthController.php:13`
  - `app/Http/Controllers/Api/HealthController.php:39`
  - `app/Http/Controllers/Api/HealthController.php:60`
  - `routes/api.php:18`

### 7) Medium — Missing tests for prior high-risk invariants
- **Status:** Resolved
- **What changed:**
  - Added targeted tests for bearer-only token enforcement, cooldown boundaries, idle timeout, impression cap, tenant attribution, and admin recovery-code lifecycle.
- **Evidence:**
  - `tests/Feature/Api/BearerTokenEnforcementTest.php:15`
  - `tests/Feature/CooldownAfterWithdrawalTest.php:18`
  - `tests/Feature/IdleSessionTimeoutTest.php:15`
  - `tests/Feature/ImpressionCapEnforcementTest.php:16`
  - `tests/Feature/TenantAttributionTest.php:22`
  - `tests/Feature/Api/AdminRecoveryCodesTest.php:21`

## Final Scoped Notes

- All previously identified issues are now statically addressed.
- Runtime behavior and integration conditions still require manual verification if needed by acceptance policy, but no scoped issue remains open based on code evidence.
# Delivery Acceptance & Project Architecture Audit (Static-Only)

## 1. Verdict

- **Overall conclusion: Partial Pass**
- The repository is substantial and close to prompt scope, but there are **material security/architecture defects** and **coverage gaps** that prevent a full pass.

## 2. Scope and Static Verification Boundary

- **Reviewed:** `README.md`, routing, middleware, policies, controllers, Livewire modules, recommender/ingestion/observability services, migrations, models, config, and all test files under `tests/`.
- **Not reviewed:** Runtime behavior under real Postgres/LAN deployment, browser rendering quality under real devices, queue timing behavior under load, and real external/internal connector endpoints.
- **Intentionally not executed:** project startup, Docker, queue workers, scheduler, tests, browser/manual flows.
- **Manual verification required:** end-to-end runtime correctness for queue timing, scheduler cadence, real health-check behavior under failure, and UX interaction fidelity.

## 3. Repository / Requirement Mapping Summary

- **Prompt core goal mapped:** offline-capable dealflow platform with intents, queue triage, admin KPI/export, security-first auth, ingestion pipeline, observability, and tenant-aware recommendations.
- **Main implementation areas mapped:** `routes/web.php`, `routes/api.php`, auth middlewares/services, `IntentSubmitter`, Livewire flows, API controllers, recommender, ingestion connectors/jobs, observability services, tenant scoping traits/migrations, and feature tests.
- **Key gap themes:** tenant scoping consistency, token handling security, recommender exposure-cap enforcement completeness, and missing tests for several prompt-critical invariants.

## 4. Section-by-section Review

### 1) Hard Gates

#### 1.1 Documentation and static verifiability
- **Conclusion: Pass**
- **Rationale:** setup/run/test/config instructions are present; route/module layout is discoverable and broadly consistent.
- **Evidence:** `README.md:14`, `README.md:178`, `README.md:234`, `bootstrap/app.php:8`, `routes/web.php:23`, `routes/api.php:14`
- **Manual verification note:** runtime correctness still requires manual execution.

#### 1.2 Material deviation from Prompt
- **Conclusion: Partial Pass**
- **Rationale:** core domain is implemented, but prompt asks frontend/backend communication via decoupled REST-style endpoints; core web workflows are implemented directly via Livewire server actions over model/service access rather than API consumption.
- **Evidence:** `README.md:178`, `app/Livewire/Projects/ViewProject.php:32`, `app/Livewire/Projects/BrowseProjects.php:66`, `app/Livewire/Intents/IntentThread.php:43`
- **Manual verification note:** manual architecture review recommended to decide whether mixed Livewire+REST meets expected “decoupled” intent.

### 2) Delivery Completeness

#### 2.1 Core requirements coverage
- **Conclusion: Partial Pass**
- **Rationale:** most core requirements exist (RBAC, intents, cooldown logic, queue, admin KPIs, exports, ingestion, observability, TOTP/recovery, lockout). Material misses/risks remain: admin-issued recovery-code workflow absent, exposure-cap enforcement path incomplete, tenant scoping inconsistencies on analytics/audit tables.
- **Evidence:** `app/Services/Intents/IntentSubmitter.php:30`, `app/Http/Controllers/Api/AdminQueueApiController.php:22`, `app/Http/Controllers/Admin/ReportController.php:17`, `app/Services/Pipeline/ImportProcessor.php:41`, `app/Services/Recommender/RecommenderService.php:63`, `app/Livewire/Auth/TwoFactorSetup.php:50`, `app/Models/RecFeedback.php:7`, `app/Models/Exposure.php:7`, `app/Models/AuditLog.php:7`
- **Manual verification note:** none.

#### 2.2 End-to-end deliverable (not demo fragment)
- **Conclusion: Pass**
- **Rationale:** complete Laravel app structure with migrations, auth, web/API surfaces, queue jobs, admin screens, exports, and non-trivial feature tests.
- **Evidence:** `composer.json:8`, `routes/web.php:37`, `routes/api.php:18`, `database/migrations/2026_01_01_000005_create_audit_and_ops_tables.php:10`, `tests/Feature/Api/IntentsApiTest.php:21`

### 3) Engineering and Architecture Quality

#### 3.1 Structure and module decomposition
- **Conclusion: Pass**
- **Rationale:** responsibilities are reasonably separated (middleware, services, policies, controllers, jobs, Livewire components).
- **Evidence:** `app/Services/Intents/IntentSubmitter.php:18`, `app/Policies/IntentPolicy.php:10`, `app/Http/Middleware/AuthenticateApiToken.php:17`, `app/Jobs/ImportDataJob.php:32`

#### 3.2 Maintainability and extensibility
- **Conclusion: Partial Pass**
- **Rationale:** generally maintainable, but tenant-scope consistency is uneven across models/tables, causing fragile isolation and analytics correctness under multi-tenant evolution.
- **Evidence:** `database/migrations/2026_02_01_000000_create_tenants_and_scope_tables.php:31`, `app/Models/AuditLog.php:7`, `app/Models/RecFeedback.php:7`, `app/Models/Exposure.php:7`, `app/Models/Concerns/BelongsToTenant.php:13`

### 4) Engineering Details and Professionalism

#### 4.1 Error handling, logging, validation, API design
- **Conclusion: Partial Pass**
- **Rationale:** strong validation/policy checks and structured logs exist, but there is a high-risk credential transport issue (`api_token` in query) and potential internal detail leakage via unauthenticated health errors.
- **Evidence:** `app/Http/Middleware/AuthenticateApiToken.php:42`, `app/Http/Controllers/Api/HealthController.php:22`, `app/Support/LogSanitizer.php:12`, `app/Http/Middleware/TraceIdMiddleware.php:32`
- **Manual verification note:** verify reverse-proxy/access-log handling for query credentials if legacy clients depend on query token mode.

#### 4.2 Product-level quality vs demo level
- **Conclusion: Pass**
- **Rationale:** application shape is product-like: account model, policies, queue, ingestion, observability, exports, multi-role UIs, and test suites.
- **Evidence:** `app/Livewire/Admin/Dashboard.php:48`, `app/Console/Commands/EvaluateAlerts.php:11`, `app/Services/Pipeline/Connectors/DatabaseConnector.php:16`, `tests/Feature/TenantIsolationBroadTest.php:22`

### 5) Prompt Understanding and Requirement Fit

#### 5.1 Goal/constraints understanding fidelity
- **Conclusion: Partial Pass**
- **Rationale:** implementation tracks most prompt semantics, but key constraints are weakened by (a) missing admin-issued recovery-code flow, (b) exposure-cap accounting not tied to recommendation impression delivery, and (c) mixed architecture against explicit decoupled REST communication requirement.
- **Evidence:** `app/Livewire/Auth/TwoFactorSetup.php:50`, `app/Services/Recommender/RecommenderService.php:63`, `app/Services/Recommender/RecommenderService.php:149`, `app/Http/Controllers/Api/ProjectsApiController.php:24`, `app/Livewire/Projects/BrowseProjects.php:55`

### 6) Aesthetics (frontend/full-stack)

#### 6.1 Visual and interaction quality
- **Conclusion: Pass (Static)**
- **Rationale:** templates show consistent design language, status badges, hover/active affordances, hierarchy, and clear workflow partitioning.
- **Evidence:** `resources/views/layouts/app.blade.php:13`, `resources/views/livewire/projects/browse-projects.blade.php:12`, `resources/views/livewire/intents/intent-thread.blade.php:9`, `resources/views/livewire/editor/intent-queue.blade.php:28`, `resources/views/livewire/admin/dashboard.blade.php:47`
- **Manual verification note:** responsive/accessibility behavior requires manual UI verification.

## 5. Issues / Suggestions (Severity-Rated)

### High

1) **High — Bearer token accepted via query parameter (`api_token`)**
- **Conclusion:** Fail
- **Evidence:** `app/Http/Middleware/AuthenticateApiToken.php:42`
- **Impact:** credentials can leak via browser history, intermediary logs, referrers, and URL-sharing; this undermines “security-first” posture.
- **Minimum actionable fix:** remove query-token fallback and accept only `Authorization: Bearer`; if migration needed, gate query tokens behind explicit short-lived compatibility flag and audit log warnings.

2) **High — Tenant scoping is inconsistent for audit/recommendation telemetry tables**
- **Conclusion:** Fail
- **Evidence:** `database/migrations/2026_02_01_000000_create_tenants_and_scope_tables.php:31`, `app/Models/AuditLog.php:7`, `app/Models/RecFeedback.php:7`, `app/Models/Exposure.php:7`, `app/Models/RecFeedback.php:10`, `app/Models/Exposure.php:9`, `app/Models/AuditLog.php:9`
- **Impact:** rows in tenant-scoped tables can default to tenant `1` and bypass global tenant filtering; threatens tenant isolation guarantees and cross-tenant analytics/audit correctness.
- **Minimum actionable fix:** add `BelongsToTenant` (and tenant reference enforcement where relevant), include `tenant_id` in fillable/write paths, and add regression tests asserting tenant attribution for these tables.

3) **High — Exposure-cap requirement is not fully enforceable from recommendation delivery path**
- **Conclusion:** Fail
- **Evidence:** `app/Services/Recommender/RecommenderService.php:63`, `app/Services/Recommender/RecommenderService.php:149`, `app/Http/Controllers/Api/ProjectsApiController.php:24`, `app/Livewire/Projects/BrowseProjects.php:55`, `app/Livewire/Projects/ViewProject.php:29`
- **Impact:** cap logic checks exposure counts, but exposures are only recorded on project view click path; repeated recommendation list impressions can bypass intended “max 3 impressions/day/project/user.”
- **Minimum actionable fix:** record exposure at recommendation impression/list-delivery time (API + Livewire recommended mode), ideally atomically with response generation.

### Medium

4) **Medium — Recovery code issuance is self-service, not admin-issued as prompted**
- **Conclusion:** Partial Fail
- **Evidence:** `app/Livewire/Auth/TwoFactorSetup.php:30`, `app/Livewire/Auth/TwoFactorSetup.php:50`, `app/Livewire/Auth/TwoFactorChallenge.php:29`
- **Impact:** requirement fidelity gap for account recovery governance in controlled/offline environments.
- **Minimum actionable fix:** implement admin-mediated recovery code issuance/rotation workflow (with audit trail) and optionally retain self-service behind policy toggle.

5) **Medium — Decoupled REST-style communication requirement is only partially met**
- **Conclusion:** Partial Fail
- **Evidence:** `README.md:178`, `app/Livewire/Projects/ViewProject.php:32`, `app/Livewire/Projects/BrowseProjects.php:66`, `app/Livewire/Intents/IntentThread.php:43`, `routes/api.php:18`
- **Impact:** frontend/backend coupling remains via server-driven Livewire internals for core workflows; weaker API-first separability than prompt states.
- **Minimum actionable fix:** route core user actions through API resources (or document/design exception explicitly with rationale and parity guarantees).

6) **Medium — Unauthenticated health endpoint can expose internal error detail**
- **Conclusion:** Partial Fail
- **Evidence:** `routes/api.php:14`, `app/Http/Controllers/Api/HealthController.php:22`, `app/Http/Controllers/Api/HealthController.php:31`
- **Impact:** unauthenticated clients can receive DB/queue exception strings, expanding reconnaissance surface.
- **Minimum actionable fix:** require auth/role for detailed health; return sanitized generic failure for public checks.

7) **Medium — Prompt-critical invariants lack direct tests (cooldown, exposure cap, idle timeout, recovery-code governance)**
- **Conclusion:** Partial Fail
- **Evidence:** `tests/Feature/Api/IntentsApiTest.php:21`, `tests/Feature/Api/ProjectEligibilityTest.php:17`, `tests/Feature/Observability/AlertEvaluationTest.php:11`, `tests/Feature/Observability/JobTracePropagationTest.php:16`, `tests/Feature/SessionRevocationTest.php:14`
- **Impact:** severe regressions in spam control/recommender policy/session-security can slip while suite remains green.
- **Minimum actionable fix:** add focused feature tests for cooldown expiry boundaries, recommendation impression cap enforcement, idle-timeout behavior, and admin-issued recovery-code lifecycle.

## 6. Security Review Summary

- **Authentication entry points — Partial Pass**
  - Web login and API token issuance share `CredentialVerifier` lockout/inactive/blacklist logic.
  - **Evidence:** `app/Livewire/Auth/Login.php:19`, `app/Http/Controllers/Api/AuthApiController.php:28`, `app/Services/Auth/CredentialVerifier.php:45`
  - Residual risk: query-token auth path.

- **Route-level authorization — Partial Pass**
  - Most sensitive web routes protected by auth/2FA/role and API by auth+blacklist+2FA+tenant middleware.
  - **Evidence:** `routes/web.php:37`, `routes/web.php:52`, `routes/api.php:18`
  - Residual risk: `/api/health` exposed publicly with detailed errors.

- **Object-level authorization — Pass**
  - Intent/project view/message/withdraw/triage checks are policy-gated.
  - **Evidence:** `app/Http/Controllers/Api/IntentsApiController.php:41`, `app/Http/Controllers/Api/MessagesApiController.php:46`, `app/Policies/IntentPolicy.php:18`, `app/Policies/ProjectPolicy.php:13`

- **Function-level authorization — Partial Pass**
  - Admin/queue actions include role assertions.
  - **Evidence:** `app/Http/Controllers/Api/AdminQueueApiController.php:25`, `app/Http/Controllers/Api/AdminQueueApiController.php:64`
  - Residual risk: reliance on controller checks rather than route middleware for some API admin paths (defense-in-depth concern).

- **Tenant / user data isolation — Partial Pass**
  - Core entities use tenant scope and tests cover broad API isolation.
  - **Evidence:** `app/Models/Concerns/BelongsToTenant.php:13`, `tests/Feature/TenantIsolationBroadTest.php:54`
  - Residual risk: tenant scope missing on `AuditLog`, `RecFeedback`, `Exposure`.

- **Admin / internal / debug endpoint protection — Partial Pass**
  - Admin web routes protected by `role:admin`.
  - **Evidence:** `routes/web.php:56`
  - Residual risk: health endpoint public and exposes failure internals.

## 7. Tests and Logging Review

- **Unit tests — Fail (insufficient)**
  - Only trivial unit sample test exists.
  - **Evidence:** `tests/Unit/ExampleTest.php:7`

- **API / integration tests — Partial Pass**
  - Strong coverage for auth/token, intent flows, queue authz, blacklist, tenant isolation, exports, and observability command behavior.
  - **Evidence:** `tests/Feature/Api/AuthApiTest.php:12`, `tests/Feature/Api/IntentsApiTest.php:21`, `tests/Feature/TenantIsolationBroadTest.php:22`, `tests/Feature/ReportExportTest.php:21`
  - Gaps remain for cooldown boundary, exposure cap, idle timeout, recovery-governance.

- **Logging categories / observability — Pass**
  - structured request logging, trace propagation middleware/job trait, alert evaluation, and metrics aggregation are implemented.
  - **Evidence:** `app/Http/Middleware/TraceIdMiddleware.php:32`, `app/Jobs/Concerns/PropagatesTraceId.php:42`, `app/Console/Commands/EvaluateAlerts.php:16`, `app/Services/Observability/Metrics.php:23`

- **Sensitive-data leakage risk in logs/responses — Partial Pass**
  - Log sanitizer redacts high-risk keys.
  - **Evidence:** `app/Support/LogSanitizer.php:12`
  - Remaining risks: query token auth path and raw exception strings in public health response.
  - **Evidence:** `app/Http/Middleware/AuthenticateApiToken.php:42`, `app/Http/Controllers/Api/HealthController.php:22`

## 8. Test Coverage Assessment (Static Audit)

### 8.1 Test Overview

- **Unit tests exist:** yes (minimal/trivial).
- **Feature/API tests exist:** yes, multiple.
- **Framework:** PHPUnit + Laravel Feature tests.
- **Entry points:** `composer test` / `php artisan test`.
- **Documentation of test command:** present.
- **Evidence:** `phpunit.xml:7`, `phpunit.xml:11`, `README.md:234`, `README.md:237`, `composer.json:50`

### 8.2 Coverage Mapping Table

| Requirement / Risk Point | Mapped Test Case(s) | Key Assertion / Fixture / Mock | Coverage Assessment | Gap | Minimum Test Addition |
|---|---|---|---|---|---|
| 401 unauthenticated API access | `tests/Feature/Api/AuthApiTest.php:12` | `/api/intents` returns 401 | sufficient | none | n/a |
| API token revocation + 2FA token gating | `tests/Feature/Api/AuthApiTest.php:59`, `tests/Feature/Api/AuthApiTest.php:78` | non-2FA token rejected, revoked token rejected | sufficient | no query-token hardening test | add negative test forbidding `api_token` query auth |
| Lockout after failed logins (5 -> 15m) | `tests/Feature/Api/LockoutLifecycleTest.php:11` | 5th fail, lock set, 6th returns 423 | sufficient | none | n/a |
| Intent create + duplicate active intent conflict | `tests/Feature/Api/IntentsApiTest.php:21`, `tests/Feature/Api/IntentsApiTest.php:37` | 201 create, 422 duplicate | basically covered | no race/concurrency static proof | add transaction/race-focused test with parallel requests |
| Max 20 active intents/user | `tests/Feature/Api/IntentsApiTest.php:66` | 21st submit fails 422 | sufficient | no concurrency stress case | add simultaneous submissions near threshold |
| 30-day cooldown after withdrawn intent | none found | n/a | **missing** | critical anti-spam rule untested | add API + service tests for before/after 30-day boundary |
| Blocked users cannot view/message intents | `tests/Feature/Api/IntentsApiTest.php:102`, `tests/Feature/Api/IntentsApiTest.php:124` | 403 for blocked pair view/message | sufficient | none | n/a |
| Object-level authorization (intent show/withdraw) | `tests/Feature/Api/IntentsApiTest.php:86`, `tests/Feature/Api/IntentsApiTest.php:164` | unrelated user 403, owner-only withdraw | sufficient | none | n/a |
| Queue/admin authorization | `tests/Feature/Api/QueueApiTest.php:20`, `tests/Feature/Api/QueueApiTest.php:58` | member denied queue; non-admin denied blacklist | sufficient | no coverage for health endpoint protection | add authz tests for health/detail modes |
| Tenant isolation across REST surfaces | `tests/Feature/TenantIsolationBroadTest.php:54`, `tests/Feature/TenantIsolationBroadTest.php:142` | cross-tenant rows excluded / 404 | basically covered | no tests for tenant attribution on audit/rec_feedback/exposure writes | add tests asserting tenant_id correctness for those tables |
| Ingestion cleansing (dedup/drop/impute/outlier) | `tests/Feature/Pipeline/ImportProcessorTest.php:14` | row counters >0, completed status | basically covered | no connector allow-list negative tests | add tests for DB/API disallowed sources |
| Observability alert threshold | `tests/Feature/Observability/AlertEvaluationTest.php:11` | alert emits when >2% errors | sufficient | none | n/a |
| Trace propagation request->job | `tests/Feature/Observability/JobTracePropagationTest.php:16` | trace bound and reused | sufficient | none | n/a |
| Recommendation exposure cap (<=3/day/project/user) | none found | n/a | **missing** | cap logic can regress undetected | add tests around repeated recommendation impressions and cap exclusion |
| Idle timeout 30 min | none found | n/a | **missing** | session security invariant untested | add middleware test around `last_activity_at` threshold |
| Admin-issued recovery code governance | none found | n/a | **missing** | prompt-specific recovery control unverified | add tests for admin issuance and one-time consumption |

### 8.3 Security Coverage Audit

- **Authentication:** **basically covered** (401/lockout/inactive/2FA token checks) by `AuthApiTest` + `LockoutLifecycleTest`.
- **Route authorization:** **basically covered** (queue/admin API checks), but public health endpoint risk not covered.
- **Object-level authorization:** **covered** for intent view/withdraw/message.
- **Tenant / data isolation:** **basically covered** on major REST surfaces, but coverage does not protect against tenant attribution bugs in non-scoped models (`AuditLog`, `RecFeedback`, `Exposure`).
- **Admin / internal protection:** **insufficient** for health/debug disclosure controls; no explicit tests for sanitized health exposure policies.

### 8.4 Final Coverage Judgment

- **Partial Pass**
- Major risks covered: auth lifecycle, core intent authz paths, tenant isolation on primary APIs, observability threshold logic.
- Major uncovered risks: cooldown anti-spam boundary, recommendation impression-cap enforcement, idle timeout, admin recovery governance, and tenant attribution for non-scoped telemetry/audit tables. The suite could still pass while severe defects remain in these areas.

## 9. Final Notes

- This report is strictly static and evidence-based; no runtime claims are made.
- Root-cause issues were prioritized over repeated symptoms.
- Manual verification is still required for deployment-specific behavior (real Postgres, queue latency under load, and live UX interactions).
