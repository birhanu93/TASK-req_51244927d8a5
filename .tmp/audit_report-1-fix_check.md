# Fix Check Re-Evaluation (Scoped to First Audit Issues)

## Verdict

- **Overall (scoped) conclusion: Pass**
- All issues raised in the first evaluation are now **resolved** by static evidence.

## Scope Boundary

- This re-evaluation is **limited to the issues identified in the first audit**.
- Static-only review: no runtime/test execution performed.

## Issue-by-Issue Re-Check

### 1) High — API authentication bypassed lockout controls
- **Status:** Resolved
- **What changed:**
  - Shared verifier introduced and used by both web and API.
  - Lockout/fail-counter logic centralized (`MAX_FAILED=5`, `LOCK_MINUTES=15`) and applied in shared path.
  - API now maps lock state to explicit locked response.
- **Evidence:**
  - `app/Services/Auth/CredentialVerifier.php:12`
  - `app/Services/Auth/CredentialVerifier.php:31`
  - `app/Services/Auth/CredentialVerifier.php:73`
  - `app/Livewire/Auth/Login.php:19`
  - `app/Http/Controllers/Api/AuthApiController.php:28`
  - `app/Http/Controllers/Api/AuthApiController.php:83`
  - `tests/Feature/Api/LockoutLifecycleTest.php:11`

### 2) High — API allowed intent creation for non-open projects
- **Status:** Resolved
- **What changed:**
  - Project eligibility (`status === open`) and capacity gate are now enforced in `IntentSubmitter`, the shared submission path used by web + API.
- **Evidence:**
  - `app/Services/Intents/IntentSubmitter.php:43`
  - `app/Services/Intents/IntentSubmitter.php:48`
  - `app/Services/Intents/IntentSubmitter.php:53`
  - `app/Http/Controllers/Api/IntentsApiController.php:47`
  - `tests/Feature/Api/ProjectEligibilityTest.php:17`
  - `tests/Feature/Api/ProjectEligibilityTest.php:47`

### 3) High — Missing request↔job trace propagation parity
- **Status:** Resolved
- **What changed:**
  - Job trace propagation trait added to capture trace at dispatch and re-bind on handle.
  - `ImportDataJob` now uses the trait and logs with propagated trace context.
  - Added dedicated trace propagation tests.
- **Evidence:**
  - `app/Jobs/Concerns/PropagatesTraceId.php:8`
  - `app/Jobs/Concerns/PropagatesTraceId.php:28`
  - `app/Jobs/Concerns/PropagatesTraceId.php:42`
  - `app/Jobs/ImportDataJob.php:27`
  - `app/Jobs/ImportDataJob.php:43`
  - `tests/Feature/Observability/JobTracePropagationTest.php:16`
  - `tests/Feature/Observability/JobTracePropagationTest.php:111`

### 4) Medium — Tenant isolation relied too heavily on app-layer scope
- **Status:** Resolved
- **What changed:**
  - New migration adds tenant FK integrity and parent `(id, tenant_id)` uniqueness strategy.
  - Added model-level cross-tenant reference guard trait as defense-in-depth.
  - Added broader tenant-isolation tests across API surfaces.
- **Evidence:**
  - `database/migrations/2026_03_01_000000_add_tenant_integrity_constraints.php:9`
  - `database/migrations/2026_03_01_000000_add_tenant_integrity_constraints.php:41`
  - `database/migrations/2026_03_01_000000_add_tenant_integrity_constraints.php:56`
  - `app/Models/Concerns/EnforcesTenantReferences.php:8`
  - `app/Models/Intent.php:14`
  - `tests/Feature/TenantIsolationBroadTest.php:54`
  - `tests/Feature/TenantIsolationBroadTest.php:181`

### 5) Medium — PostgreSQL system-of-record posture unclear
- **Status:** Resolved
- **What changed:**
  - Documentation and env template now explicitly state PostgreSQL as canonical for production/offline deployments; SQLite positioned as local-dev only.
- **Evidence:**
  - `README.md:6`
  - `README.md:46`
  - `.env.example:24`
  - `.env.example:30`

### 6) Medium — Test coverage gaps on critical invariants
- **Status:** Resolved
- **What changed:**
  - Added focused tests for lockout lifecycle, project eligibility constraints, broad tenant isolation, and job trace propagation.
- **Evidence:**
  - `tests/Feature/Api/LockoutLifecycleTest.php:11`
  - `tests/Feature/Api/ProjectEligibilityTest.php:17`
  - `tests/Feature/TenantIsolationBroadTest.php:22`
  - `tests/Feature/Observability/JobTracePropagationTest.php:14`

### 7) Low — README claims stronger than static proof
- **Status:** Resolved
- **What changed:**
  - README now aligns claims with concrete implementation artifacts (shared credential verifier, shared intent eligibility enforcement, queued job trace propagation details).
- **Evidence:**
  - `README.md:117`
  - `README.md:132`
  - `README.md:157`

## Residual Notes (Scoped)

- No unresolved items remain from the first audit’s issue list based on static evidence.
- Runtime behavior is still subject to manual verification if required by acceptance policy, but no scoped issue remains “open” statically.
