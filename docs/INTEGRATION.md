# Integrating the package into a Laravel application

How an application adopts `uchejnr/prembly-kyc-integration` for its own KYC. **AppluxMax is the reference implementation** (`~/Herd/appluxmax-api`, `DECISIONS.md` A-43 to A-45, T-149 to T-158); file paths below point to it.

The package is provider integration only. Each application keeps, in its own code and database, everything else:

| The package | The application |
|---|---|
| HTTP client, authentication, BVN, NIN, liveness and face-match calls | KYC rules and policies (thresholds, what goes to staff, limits) |
| Input validation before any request | User records, KYC items, verification history |
| Normalised statuses, billing per attempt, result DTOs | Encryption, evidence retention and deletion |
| Safe retries; an observer for every attempt | Attempt and billing records (its own table) |
| | Admin screens, monitoring, export, audit log |
| | Credentials, in its own environment |

Nothing is shared between applications: no database, no credentials file, no admin. Two applications on one Prembly organisation are told apart by `PREMBLY_APP_TAG` (sent as `metadata.app`).

---

## 1. Install

During development, a Composer path repository; once published, the private Git repository at a tagged version:

```json
"repositories": [{ "type": "vcs", "url": "git@github.com:uchejnr/prembly-kyc-integration.git" }],
"require": { "uchejnr/prembly-kyc-integration": "^0.1" }
```

Each server needs read access to the repository (a read-only deploy key, or a token in Composer's `auth.json`, never committed). Requires PHP ^8.3, Laravel 13 and Guzzle 8 (Guzzle 8 is what lets the package tell "never sent" from "sent, no answer").

## 2. Credentials and settings

The secret key lives **only in the application's environment**: `PREMBLY_API_KEY=test_sk_…` (sandbox) or `live_sk_…` (live). Never in the package, the client app, logs, chat or Git.

- **Simple applications:** publish the config (`php artisan vendor:publish --tag=prembly-config`) and set the application's own defaults there. AppluxMax does this (`config/prembly.php`) to own its time limits (§7).
- **Applications with their own credential layer** (for example a provider registry reading an environment-backed credential store): read the key there and build `Credentials::fromSecretKey($key)` and `ClientOptions` yourself; the package's auto-registered `PremblyClient` binding is then simply unused.

In production, refuse to boot unless `$credentials->isLive()` and `$options->usesOfficialHost()` (AppluxMax: `AppServiceProvider::premblyVerifier()`). Add each server's IP to Prembly's whitelist.

## 3. The adapter

Write one adapter class in the application's integration layer, implementing the application's own KYC contract. It is the only code that knows Prembly. Reference: `app/Integrations/Kyc/PremblyKycVerifier.php`.

- **One `PremblyClient` per logical check**, built with an observer bound to that check, so every attempt is attributed to the right user and check:
  ```php
  new PremblyClient($credentials, $options, $http, new PremblyAttemptRecorder($attemptLog, $checkReference));
  ```
- **Send the check id as metadata** (`new RequestContext($checkId)`), never personal data.
- **Map statuses to the application's outcomes.** AppluxMax's mapping (its owner's decisions, not the package's):

  | Call | Prembly | AppluxMax outcome |
  |---|---|---|
  | `verifyBvn`, `verifyNin` | `00` with names | verified (names then matched to the account) |
  | | `01` not found | refused |
  | | `07` blocked or watchlisted | staff decide (A-43(e)) |
  | `checkLiveness` | `confidenceBasisPoints` ≥ 9000 | verified, continue to the match |
  | | 7000–8999 | staff decide |
  | | < 7000, or HTTP 422 | refused: retake the photo |
  | `matchFaceToBvn` | any completed comparison | **staff decide** while the face-match scale is unconfirmed (A-44, Q-26) |
  | | HTTP 422 | refused: retake the photo |
  | any | everything else | unavailable: answer 503, retry later |

  Log `needsAttention()` statuses (credentials, wallet, forbidden) as critical, with the operation and status only.
- **Keep the confidence raw** for face matches (`reportedConfidence`) and convert with an explicit `ConfidenceScale` only once Prembly confirms the scale.

## 4. Recording every attempt

Bind an observer that writes one row per HTTP attempt to the application's own table. Reference: migration `2026_11_27_000100_create_kyc_provider_requests_table.php`, `app/Domain/Kyc/KycProviderRequests.php`, `app/Integrations/Kyc/PremblyAttemptRecorder.php`.

- Insert the row as `initiated` in `attemptStarting`. **If that insert fails, let it throw:** the package then sends nothing, so no charge is ever unrecorded.
- Complete it as `processed` in `attemptFinished`: status, HTTP status, response code, `was_charged` **exactly as reported** (`null` = unknown, never assumed), amount in minor units, currency, Prembly's reference, times. If this write fails, log critically with the reconciliation details instead of losing the user's answer.
- Key rows by the logical check id and attempt number (unique together), so retries are separate rows of one check and nothing is counted twice.
- Store no number, name, image or response body.
- **Retention:** when the application purges a person's KYC evidence, clear the user and check links on these rows and keep the billing facts (AppluxMax A-43(k), `AccountDeletions::purgeRetained`).

## 5. Validation and paid-call protection

The package refuses malformed numbers and images before sending, but the application stays the authoritative layer: validate `\A[0-9]{11}\z` first, and add the application's own protections against needless paid calls. AppluxMax: BVN and NIN daily limits, a 24-hour memory of numbers Prembly refused (never of unanswered checks), one check at a time per user, and an **Identity checks** switch that pauses every paid call (T-157).

## 6. Monitoring and export

Build the dashboard in the application's admin, from its own attempt table. Reference: `app/Domain/Kyc/KycMonitoring.php`, `KycMonitoringFilter.php`, `app/Filament/Resources/KycMonitoring/`, tests `tests/Feature/Admin/KycMonitoringTest.php`.

- Count **logical checks** (first attempts) apart from **HTTP attempts** (retries).
- Charges: charged, not charged and **unknown** (never counted as either); amounts only where charged. AppluxMax labels unknown HTTP 422 rows "not billed, per the provider's support" for information only (A-45).
- Outcomes from the per-check records are each check's own result, not the final KYC decision (a confirmed number with a different name still goes to staff); say so on the screen (T-158).
- Filter by whole local days; one filter rule for the list, the totals and the export.
- Restrict who sees which part (AppluxMax: `kyc.monitoring` for billing and usage; who made a check and outcomes also need `kyc.review`).
- Export as a streamed CSV without personal data, guarded against spreadsheet formulas, audited with its filters and row count.
- **Shared Prembly wallet:** if several applications use one organisation, the wallet's fall equals the sum of every application's charged amounts; each dashboard shows only its own.

## 7. Time limits

A call's worst case is `attempts × PREMBLY_TIMEOUT_SECONDS + (attempts − 1) × PREMBLY_MAX_RETRY_WAIT_SECONDS`. With AppluxMax's settings (2 attempts, 20 s, 3 s) that is 43 s per call and 86 s for a face check (liveness then match). Keep below it: the client app's wait for a face photo, the web server and PHP limits, any session or claim locks, the queue job's `$timeout` (number of calls × worst case) and the worker's `--timeout`. AppluxMax enforces this in `tests/Feature/Contract/QueueTimeoutsTest.php` (T-155).

## 8. Testing

- Never let tests reach Prembly: fake HTTP (`Http::preventStrayRequests()`) and test the real adapter on faked answers shaped like the documentation (AppluxMax `tests/Feature/Kyc/PremblyKycTest.php`).
- **Guard the test environment first** (AppluxMax T-150): refuse to run with a cached configuration, a non-test database, or real cache, queue or mail drivers. A stale `config:cache` once sent a test run to a development database.
- Validate in the sandbox with a `test_sk_` key: it answers fixed samples and never charges, so it proves shapes and wiring, not real-world matching.
- Before customers, run a controlled live test (AppluxMax `deploy/prembly-production-test.md`).

## 9. Security checklist

- [ ] Key only in the server environment; production refuses sandbox keys and other hosts.
- [ ] Server IP in Prembly's whitelist.
- [ ] Nothing listens to Laravel's HTTP client events (they carry request bodies and the key).
- [ ] No personal data in `RequestContext` metadata, logs, the attempt table or exports.
- [ ] Registry photos and phone numbers never stored (the package doesn't return them).
- [ ] Never `var_export` credentials, numbers or images.
- [ ] Provider names never reach the client app's API responses.
- [ ] A data-processing agreement with Prembly; retention decided by the application's compliance owner.
