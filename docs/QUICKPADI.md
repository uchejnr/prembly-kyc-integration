# QuickPadi: adopting the package (Prembly phase 7, documentation only)

A plan for QuickPadi to move its KYC to Prembly **on its own**, after AppluxMax. Written 2026-11-27 from a read-only look at `~/Herd/quickpadi-api` (commit `b1830f1`) and `~/Flutter/quickpadi`; nothing in QuickPadi was changed. Read `INTEGRATION.md` first.

QuickPadi keeps its own API, server, database, users, KYC records, admin, audit log and billing monitoring. It shares only the package (and, initially, the Prembly organisation).

## 1. Where QuickPadi starts

QuickPadi was forked from AppluxMax on 2026-10-14 and still mirrors it closely, which makes the move straightforward:

| | QuickPadi today | Consequence |
|---|---|---|
| KYC contract | `App\Integrations\Contracts\KycVerifier` (`checkIdentityNumber`, `matchSelfie`, `checkLiveness`), **without** `isLiveService()` | Extend it as AppluxMax did (T-152), minus `isLiveService` unless needed |
| Provider selection | `ProviderRegistry` + `StandardProviders` definitions, `SwitchableKycVerifier`, **Admin → Providers** page (`providers.manage`) with connection tests | Prembly becomes a new `ProviderDefinition`; the admin switch selects it |
| Credentials | `EnvironmentCredentialStore`: values from the server `.env`, mapped only in `config/credentials.php` | Fits the rule "each application's own `.env`" |
| KYC flows | Same as AppluxMax: `POST /kyc/bvn`, `/kyc/liveness`, `/kyc/liveness/{session}`, `/kyc/tiers/{level}`; `BvnVerifications`, `LivenessVerifications`, `KycVerification`, `KycSubmissions`, `KycChecks` | The AppluxMax domain changes port almost line for line |
| `kyc_checks.provider` | The active provider's key (`ActiveProviders`) | Unchanged |
| Dojah | `DojahKycVerifier`, its `StandardProviders` definition, `credentials.providers.dojah`, `DOJAH_*` | Removed only after Prembly is validated |
| Sandbox selfie override | `SandboxSelfieOverrides`, `Permission::OverrideSandboxSelfie`, `KYC_SANDBOX_*` (Dojah-specific) | Removed with Dojah |
| PIN recovery face step | Not present | One face path only |
| Admin roles | Super admin, Finance, Support, Auditor, Compliance (same as AppluxMax) | Same permission split for monitoring |
| Test safety guard | **Not present** (no config-cache or database check in `tests/TestCase.php`) | **Port T-150 before anything else** |
| Time limits | KYC job 150 s, worker 180 s, Nginx 120 s, liveness and BVN locks 120 s, app wait 90 s (`_verificationTimeout`) | Apply T-155 (§3, step Q8) |
| Client app | `~/Flutter/quickpadi`: one still photo with the `camera` package, no provider SDK | No app change needed |

## 2. Decisions QuickPadi's owner records first (its own `DECISIONS.md`)

AppluxMax's decisions A-43 to A-45 and T-149 to T-158 are not automatically QuickPadi's. Decide and record:

1. Prembly replaces Dojah for QuickPadi, through this package.
2. **Own secret key** for QuickPadi if Prembly allows several keys per organisation (Q-26 (1)); otherwise the shared key, kept only in QuickPadi's server `.env`. `PREMBLY_APP_TAG=quickpadi` either way, and QuickPadi's server IP in the whitelist.
3. Watchlisted BVN (`07`): staff review, never automatic? (AppluxMax: yes, A-43(e).)
4. NIN protections: daily limit per Lagos day and 24-hour refusal memory? (AppluxMax: 5 and yes, A-43(f).)
5. Liveness bands (AppluxMax: ≥ 90 % verified, 70–90 % staff, < 70 % retake, A-43(j)).
6. Face matches while Prembly's scale is unconfirmed: staff decide? (AppluxMax: yes, A-44.)
7. Billing presentation of unreported 422 charges (AppluxMax: unknown, labelled, A-45).
8. Monitoring permission and role split (AppluxMax: `kyc.monitoring`; Finance billing only), CSV export, retention of billing rows after purges (A-43(h), (i), (k)).
9. An identity-checks pause switch (AppluxMax T-157). QuickPadi's provider switch selects a provider; it is not a pause.

## 3. Phases (one at a time, each reported and approved)

**Q0. Safety first.** Port the test guard (AppluxMax `tests/TestCase.php` `createApplication()` and `unsafeEnvironmentReasons()`, `tests/MySql/MySqlTestCase.php`, `tests/Unit/TestSafetyGuardTest.php`) with `quickpadi_testing` as the approved database. Run `php artisan config:clear` before any test run. Do not run the suite until the guard is in.

**Q1. Install and credentials.** Require the package. Add a `prembly` scope to `config/credentials.php` (`secret_key` ⇐ `PREMBLY_API_KEY`, `base_url` ⇐ `PREMBLY_BASE_URL`, default `https://api.prembly.com`). Publish `config/prembly.php` for the time limits (20 s per attempt, 10 s to connect) and the app tag. Document the variables in `.env.example`; keep `.env.testing` empty of keys (extend its architecture test).

**Q2. Contract and domain.** Port from AppluxMax (T-152):
- `app/Integrations/Contracts/Kyc/CheckReference.php`, `ProviderAttempt.php`, `ProviderAttemptLog.php`; the extra fields on `LivenessCheck` and `SelfieCheck`; the `KycVerifier` methods taking a `CheckReference`.
- `KycChecks::record(…, ?CheckReference)`; `BvnVerifications`, `KycVerification` (`checkNumber`, `decideNumber` with `Inconclusive` → staff, `selfieOutcome` returning a staff note, `decideSelfie` with the note), `LivenessVerifications`.
- `SwitchableKycVerifier` forwards the new arguments; `MockKycVerifier` and `DojahKycVerifier` take them (Dojah records no attempts).

**Q3. The adapter in the registry.** Port `PremblyKycVerifier.php` and `PremblyAttemptRecorder.php`. Add a `StandardProviders` definition:
- descriptor `ProviderKind::Kyc`, key `prembly`, label `Prembly`, integrated;
- credential rules: `secret_key` must be `test_sk_…` or `live_sk_…`, and **`live_sk_` only in production**; `base_url` must be `https://api.prembly.com` in production;
- factory: `new PremblyKycVerifier(Credentials::fromSecretKey(…), ClientOptions::fromConfig(['base_url' => …] + config('prembly')), app(Factory::class), app(ProviderAttemptLog::class), $verifyAt, $reviewFrom)`;
- **connection test:** the package has no free "check my key" call yet. Until one is added (verify a non-billable endpoint in Prembly's documentation first, for example the wallet), make the Providers page report "connection test not available" rather than spending a paid check.

**Q4. Attempt records.** Port the migration `create_kyc_provider_requests_table`, the model, `App\Domain\Kyc\KycProviderRequests` (bound to `ProviderAttemptLog`) and the anonymisation in QuickPadi's retention purge. Port `HttpClientEventsTest` and add `prembly` to QuickPadi's layering provider names.

**Q5. Protections and policies.** As decided in §2: NIN limit and refusal memory (`KycSubmissions`), watchlist to staff, liveness bands (`quickpadi.kyc.liveness.*`), the face-match rule, the identity-checks switch (`FeatureFlag::KycChecks`, `KycAvailability`).

**Q6. Monitoring dashboard.** Port `KycMonitoring.php`, `KycMonitoringFilter.php`, `app/Filament/Resources/KycMonitoring/` (resource, list page, three widgets), the Blade view, `Permission::MonitorKyc` with QuickPadi's role grants and label, and `KycMonitoringTest`. Replace "AppluxMax" in screen text.

**Q7. Sandbox validation.** With QuickPadi's `test_sk_` key: the package's sandbox calls, then an end-to-end run through QuickPadi's domain on `quickpadi_testing` only (AppluxMax T-158 did this). Check DNS and connection times to `api.prembly.com` from the machine.

**Q8. Time limits.** QuickPadi's KYC job (150 s) and worker (180 s) were sized for Dojah. With 43 s per call: job `$timeout` 180, worker `--timeout=210` (below `retry_after` 240), and port AppluxMax's `QueueTimeoutsTest` checks (face check 86 s < the app's 90 s and the 120 s locks; BVN 43 s < its 120 s claim).

**Q9. Remove Dojah and the override** (after Q7 passes): the adapter and its tests, its `StandardProviders` definition, `credentials.providers.dojah`, `DOJAH_*`, `SandboxSelfieOverrides` and its permission, settings, action and tests; convert the tests that used the real Dojah adapter to the real Prembly adapter on faked HTTP (AppluxMax T-154).

**Q10. Production.** Copy and adapt AppluxMax's `deploy/prembly-production-test.md`: live key only on QuickPadi's server, whitelist, data-processing agreement, consenting volunteers, reconciliation against the Prembly wallet.

## 4. One organisation, two applications

- Each application records only its own attempts; neither can see the other's data.
- `metadata.app` (`appluxmax` / `quickpadi`) appears on every request and in Prembly's dashboard.
- **The Prembly wallet is shared:** its fall equals AppluxMax's charged total plus QuickPadi's. Reconcile against both exports together, by provider reference.
- A shared key means a leak on either server exposes both; ask Prembly for one key per application (Q-26 (1)) and rotate through each server's `.env`.

## 5. Estimated scope

About the size of AppluxMax's phases 4 to 6: no new package, one migration, no mobile API or app change. The largest parts are the domain port (Q2), the monitoring dashboard (Q6) and converting Dojah-based tests (Q9).
