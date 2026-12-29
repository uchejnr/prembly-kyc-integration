# Integrating the package into a Laravel application

How a Laravel application adopts `uchejnr/prembly-kyc-integration` for its own identity checks. Read the [README](../README.md) first.

The package is provider integration only. Your application keeps everything else, in its own code and database:

| The package | Your application |
|---|---|
| HTTP client, authentication, BVN, NIN, liveness and face-match calls | KYC rules and policies (thresholds, what goes to manual review, limits) |
| Input validation before any request | User records, verification records and history |
| Normalised statuses, billing per attempt, result objects | Encryption, evidence retention and deletion |
| Safe retries; an observer for every attempt | Attempt and billing records (your own table) |
| | Admin screens, monitoring, export, audit log |
| | Credentials, in your own environment |

Several applications can share the package without sharing anything else: no database, no credentials file, no admin. If they share one Prembly organisation, tell them apart with `PREMBLY_APP_TAG` (sent as `metadata.app`).

---

## 1. Install

```bash
composer require uchejnr/prembly-kyc-integration
```

See the README's *Installation* section if the package isn't available from Packagist yet. Requires PHP ^8.3, Laravel 13 and Guzzle ^8.6.4 (Guzzle 8 is what lets the package tell "never sent" from "sent, no answer").

## 2. Credentials and settings

The secret key lives **only in your application's environment**: `PREMBLY_API_KEY=test_sk_…` (sandbox) or `live_sk_…` (live). Never in the package, a client app, logs or version control.

- **Most applications:** set the `PREMBLY_*` variables. Publish the config (`php artisan vendor:publish --tag=prembly-config`) only if you want to set your own defaults in code, for example the time limits (§7).
- **Applications with their own credential layer** (for example a provider registry reading an environment-backed credential store): read the key there and build `Credentials::fromSecretKey($key)` and `ClientOptions` yourself; the package's auto-registered `PremblyClient` binding is then simply unused.

In production, refuse to boot unless `$client->isLive()` and `$client->usesOfficialHost()` are both true. Add each server's IP address to Prembly's whitelist.

## 3. The adapter

Write one adapter class in your application's integration layer, implementing your own KYC interface. Keep it the only code that knows about Prembly, so the rest of the application depends on your interface, not on this package.

- **One `PremblyClient` per logical check**, built with an observer bound to that check, so every attempt is attributed to the right user and check:
  ```php
  new PremblyClient($credentials, $options, $http, new MyAttemptRecorder($checkId));
  ```
- **Send your check id as metadata** (`new RequestContext($checkId)`), never personal data.
- **Map statuses to your own outcomes.** The package reports what Prembly said; your application decides what it means. Decide at least:

  | Situation | Questions to answer |
  |---|---|
  | `verifyBvn` / `verifyNin` succeeded | How are the returned names and date of birth compared with the account? |
  | `NotFound` (`01`) | Refuse? Remember the refusal for a while, to avoid paying again for the same number? |
  | `Blocked` (`07` or a `watchListed` record: blocked or watchlisted) | Refuse, or send to manual review? |
  | `checkLiveness` succeeded | Which `confidenceBasisPoints` pass, go to review, or fail? Prembly's biometrics guide gives example bands (accept above 90 %, review 70–90 %, reject below); the choice is yours. |
  | `matchFaceToBvn` / `matchFaceToNin` succeeded | How to treat `matched` and `reportedConfidence` while the confidence scale is undocumented (see the README). Manual review is the safe default. |
  | `FaceNotAccepted` (HTTP 422) | Ask the person to retake the photo? |
  | `needsAttention()` statuses | Alert your team: credentials, wallet or account set-up. Log the operation and status only. |
  | Anything else | Treat as temporarily unavailable and let the person try again later. |

- **Keep the face-match confidence raw** (`reportedConfidence`) and convert it with an explicit `ConfidenceScale` only once Prembly documents the scale.

## 4. Recording every attempt

Bind a `RequestObserver` that writes one row per HTTP attempt to your own table.

- Insert the row as *initiated* in `attemptStarting`. **If that insert fails, let it throw:** the package then sends nothing, so no charge is ever unrecorded.
- Complete it in `attemptFinished`: status, HTTP status, response code, `wasCharged` **exactly as reported** (`null` = unknown, never assumed), amount in minor units, currency, Prembly's reference and times. If this write fails, log the reconciliation details instead of losing the answer.
- Key rows by your check id and the attempt number (unique together), so retries are separate rows of one check and nothing is counted twice.
- Store no identity number, name, image or response body.
- **Retention:** when you purge a person's verification evidence, you can unlink these rows from the person and keep the billing facts for financial audit.

## 5. Validation and paid-call protection

The package refuses malformed numbers and images before sending, but your application remains the authoritative validation layer: validate `\A[0-9]{11}\z` in your own request validation first. Consider your own protections against needless paid calls, for example per-user daily limits, remembering numbers Prembly refused (never unanswered checks), one check at a time per user, and a switch that pauses every paid call.

## 6. Monitoring and export

If you build a dashboard, build it in your application, from your own attempt table.

- Count **logical checks** (first attempts) separately from **HTTP attempts** (retries).
- Charges: charged, not charged and **unknown** (never counted as either); amounts only where charged.
- A provider result is not necessarily your final decision (a confirmed number with a different name may still need review); label the figures accordingly.
- Restrict who sees billing, usage and personal data separately.
- Export without personal data, and guard CSV cells against spreadsheet formulas.
- **Shared Prembly wallet:** if several applications use one organisation, the wallet's fall equals the sum of every application's charged amounts; each dashboard sees only its own.

## 7. Time limits

A call's worst case is `attempts × PREMBLY_TIMEOUT_SECONDS + (attempts − 1) × PREMBLY_MAX_RETRY_WAIT_SECONDS`. With 2 attempts, a 20 s timeout and a 3 s wait, that is 43 s per call and 86 s for a face check (liveness, then a match). Keep every limit around a call above its worst case: the client app's wait, the web server and PHP limits, session or lock timeouts, the queue job's `$timeout` (number of calls × worst case) and the worker's `--timeout`.

## 8. Testing

- Never let tests reach Prembly: fake HTTP (`Http::preventStrayRequests()`) and test your real adapter on faked answers shaped like the documentation. `tests/Fixtures/PremblyResponses.php` in this repository shows the documented shapes.
- Make sure tests can't run against a real database or a cached configuration (`php artisan config:clear`): a stale `config:cache` overrides `phpunit.xml`.
- A `test_sk_` key reaches Prembly's sandbox, which answers fixed samples and never charges: it proves request shapes and wiring, not real-world matching. Sandbox calls don't appear on the Prembly Report Portal.
- Before going live, run a controlled live test with consenting volunteers and reconcile the charges against the Prembly wallet.

## 9. Security checklist

- [ ] Key only in the server environment; production refuses sandbox keys and other hosts.
- [ ] Server IP addresses in Prembly's whitelist.
- [ ] Nothing listens to Laravel's HTTP client events for Prembly requests (they carry request bodies and the key).
- [ ] No personal data in `RequestContext` metadata, logs, the attempt table or exports.
- [ ] Registry photos and phone numbers never stored (the package doesn't return them).
- [ ] Never `var_export` credentials, numbers or images.
- [ ] Provider details not exposed to end users.
- [ ] A data-processing agreement with Prembly; retention decided by your compliance owner.
