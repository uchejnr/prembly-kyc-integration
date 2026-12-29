# uchejnr/prembly-kyc-integration

Prembly identity verification for Laravel: **BVN**, **NIN**, **passive liveness** and **face matching**, with normalised results and the billing information of every HTTP attempt.

It is **provider integration only**. The package holds no credentials, no database, no business rules, no thresholds and no admin screens. Each application that installs it keeps its own keys, KYC policies, records, retention, audit and billing monitoring.

Requirements: PHP ^8.3, Laravel 13 (`illuminate/http`, `illuminate/support`), Guzzle ^8.6.4.

**Adopting it in an application:** read [docs/INTEGRATION.md](docs/INTEGRATION.md).

This is an independent, community package. It is not made, endorsed or supported by Prembly. You need your own Prembly account and keys; Prembly's terms and pricing apply to every call.

---

## Installation

```bash
composer require uchejnr/prembly-kyc-integration
```

If the package isn't on Packagist yet, add the GitHub repository to your application's `composer.json` first:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/uchejnr/prembly-kyc-integration" }
]
```

To work on the package alongside an application, use a path repository instead:

```json
"repositories": [
    { "type": "path", "url": "../prembly-kyc-integration" }
]
```

The service provider is discovered automatically.

## Configuration

All settings come from the **application's** environment. Publish the config file only if you want to change it:

```bash
php artisan vendor:publish --tag=prembly-config
```

| Variable | Default | Meaning |
|---|---|---|
| `PREMBLY_API_KEY` | *(empty)* | Secret key from the Prembly dashboard: `live_sk_…` (live) or `test_sk_…` (sandbox). Public keys (`…_pk_…`) are refused. **Server only.** |
| `PREMBLY_BASE_URL` | `https://api.prembly.com` | Sandbox and live share this host; the key decides. Must be `https://`. |
| `PREMBLY_TIMEOUT_SECONDS` | `30` | Whole-request timeout (1–120). Liveness and face matching are slow. |
| `PREMBLY_CONNECT_TIMEOUT_SECONDS` | `5` | Connection timeout (1 to the timeout). |
| `PREMBLY_MAX_ATTEMPTS` | `2` | HTTP attempts per verification, retries included (1–3; 1 disables retries). |
| `PREMBLY_MAX_RETRY_WAIT_SECONDS` | `3` | Longest pause before a retry (0–10), including a 429's `wait_seconds`. |
| `PREMBLY_BVN_CHANNEL` | `bvn_basic` | `bvn_basic` or `bvn` (standard) for `verifyBvn()`. A BVN that `bvn_basic` answers `01` for may be found by `bvn`. |
| `PREMBLY_NIN_CHANNEL` | `nin_level_2` | `nin_level_2` or `nin_basic` for `verifyNin()`. |
| `PREMBLY_MAX_IMAGE_BYTES` | `8388608` | Largest face image accepted (bytes, before encoding). |
| `PREMBLY_APP_TAG` | *(none)* | Sent as `metadata.app`, so one Prembly organisation can tell its applications apart. Letters, digits, `.`, `_`, `-`. |

Resolving `PremblyClient` without a usable key throws `InvalidConfiguration`; the application still boots without one.

## Usage

```php
use PremblyKyc\Input\IdentityNumber;
use PremblyKyc\Input\RequestContext;
use PremblyKyc\PremblyClient;

$prembly = app(PremblyClient::class);

// Throws InvalidInput, before any request, unless it is exactly 11 ASCII digits.
$bvn = IdentityNumber::bvn($digits);

// Your own reference for this check (no personal data): echoed back by Prembly.
$context = new RequestContext(checkId: $checkUlid);

$identity = $prembly->verifyBvn($bvn, $context);          // bvn_basic or bvn
$identity = $prembly->verifyNin(IdentityNumber::nin($n)); // nin_level_2 or nin_basic

$selfie   = $prembly->faceImage($jpegBytes);              // JPEG or PNG, size-capped
$liveness = $prembly->checkLiveness($selfie, $context);   // liveliness_check
$match    = $prembly->matchFaceToBvn($selfie, $bvn);      // bvn_w_face
$match    = $prembly->matchFaceToNin($selfie, $nin);      // nin_w_face
$match    = $prembly->compareFaces($documentImage, $selfie); // image_comparison
```

All channels are `POST https://api.prembly.com/api/v1/verification/api/{channel}/` with the `X-API-Key` header ([Prembly API reference](https://docs.prembly.com/api-reference)).

### Results

Provider problems **never throw**. Every method returns a result with a `status` and every HTTP attempt it made (`attempts`, retries included, in order). Only invalid input throws (`InvalidInput`), before anything is sent.

| Result | Set on success |
|---|---|
| `IdentityResult` | `firstName`, `middleName`, `lastName`, `dateOfBirth` (`Y-m-d`, or null if unreadable). Nothing else from the record (photo, phone numbers, address) is read or kept, except `watchListed`, which turns the result into `Blocked`. |
| `LivenessResult` | `confidenceBasisPoints` (0–10000; 9000 = 90 %) from `confidence_in_percentage` (or `confidence` as a 0–1 fraction), and `reportedConfidence` as sent (decimal text, up to 12 decimal places). |
| `FaceMatchResult` | `matched` (Prembly's `face_data.status`, or null for `compareFaces`), `reportedConfidence` as sent (decimal text, up to 12 decimal places), and `faceResponseCode`. |

`$result->succeeded()` means Prembly performed the check (`00`) and the answer was usable. It says nothing about whether the person passes: **thresholds and decisions belong to the application.**

#### Face-match confidence scale

Prembly's documentation shows face-match confidences on different scales (a `bvn_w_face` sample shows `0.040414428711` labelled "Face Match"; a `nin_w_face` sample shows `99.98`). The package therefore keeps the number exactly as reported and converts it only on an explicit, confirmed scale:

```php
use PremblyKyc\Result\ConfidenceScale;

$points = $match->confidenceBasisPoints(ConfidenceScale::Percent); // null if out of range
```

A value outside the chosen scale's range gives `null`, never a guess. Confirm the scale with Prembly before enforcing a threshold.

### Statuses

From Prembly's [error reference](https://docs.prembly.com/api-reference/errors). Account and throttling statuses are checked first, then `response_code`, then the HTTP status. Prembly answers most outcomes with HTTP 200.

| `ProviderStatus` | From | Retried | Meaning |
|---|---|---|---|
| `Success` | `00` (HTTP 200, `status: true`, usable data) | | Check performed |
| `NotFound` | `01` | | No record; don't retry the same number |
| `SourceUnavailable` | `02` | yes | Source down; not processed |
| `NoWallet` | `03` | | Needs attention |
| `InsufficientFunds` | `04`, HTTP 402 | | Needs attention |
| `InvalidRequest` | `05`, HTTP 400 | | The request was refused |
| `PartialMatch` | `06` | | Combined checks only |
| `Blocked` | `07`, or `00` with a `watchListed` record (the attempt keeps `Success` and `00`) | | BVN blocked or watchlisted |
| `AlreadyVerified` | `08` | | Duplicate prevention is on |
| `FaceNotAccepted` | HTTP 422 on a face channel | | No usable face, or liveness failed |
| `Unauthorized` | HTTP 401 | | Wrong key or inactive organisation; needs attention |
| `Forbidden` | HTTP 403 | | Organisation not verified, or IP not whitelisted; needs attention |
| `RateLimited` | HTTP 429 | if the wait fits | Throttled |
| `ServiceUnavailable` | HTTP 503 | yes | Not processed |
| `ProviderError` | `99`, HTTP 500, other statuses | | Outcome unknown |
| `Malformed` | an unusable 200 | | Content can't be used (billing is still recorded) |
| `Unreachable` | connection never established | yes | Nothing was sent |
| `Timeout` | sent, no complete answer | | May have been processed **and charged** |

Helpers: `isDefinitive()`, `isRetryable()`, `needsAttention()`, `wasAnswered()`.

### Billing

Each `Attempt` carries `billing` exactly as Prembly reported it:

- `wasCharged`: `true`, `false`, or **`null` when Prembly didn't say** (no answer, no `billing_info`, or a non-boolean). Unknown is never assumed to be charged or free.
- `amountMinor`: the amount in minor units (kobo), parsed from Prembly's decimal string without floating point; null if unreadable.
- `currency`: ISO code, when valid.

Each attempt may be charged separately, so account for **every attempt**, not just the result.

### Retries

At most `PREMBLY_MAX_ATTEMPTS`, and only when Prembly documents the request as **not processed**: `02`, a 429 whose `wait_seconds` fits `PREMBLY_MAX_RETRY_WAIT_SECONDS`, 503, or a connection that was never established (Guzzle 8 `ConnectException`). A timeout after sending, a broken transfer, `99` and 500 are **never** retried, because Prembly may already have processed and charged them. Leave those to the application's own retry policy.

### Recording every attempt

Bind your own `RequestObserver` to record attempts in your database:

```php
use PremblyKyc\Observer\RequestObserver;

$this->app->bind(RequestObserver::class, MyProviderRequestRecorder::class);
```

`attemptStarting(AttemptStart)` runs **before** each request is sent; `attemptFinished(Attempt)` after its answer (or its absence) is known. Each attempt gets exactly one of each, in order. Exceptions are not caught: if `attemptStarting` throws, nothing is sent; if `attemptFinished` throws, the request was already made (and may have been charged), so record reliably. An `Attempt` holds no identity data, image or response body, so it is safe to store and log.

## Security

- The secret key is read only from the application's configuration. It is hidden from stack traces (`#[SensitiveParameter]`), `var_dump`/`print_r` (`__debugInfo`), JSON encoding and serialisation (refused). **`var_export` is not covered**: never export credentials, identity numbers or images.
- Identity numbers and images are validated before any request and hidden in the same way.
- HTTPS only; redirects are never followed, so the key and identity data reach only the configured host. BVNs and NINs travel in the request body, never the URL.
- Transport errors are dropped unread (their messages can contain request details). The package logs nothing.
- Results never keep registry photos, phone numbers, addresses, the submitted image or the response body.
- `RequestContext` metadata is sent to Prembly: **never put personal data in it.**
- Laravel fires HTTP client events (`RequestSending`, `ResponseReceived`) whose payloads include request bodies and headers. Applications must not log or record those events for Prembly requests.

See [SECURITY.md](SECURITY.md).

## Development

```bash
composer install
composer ci   # Pint, Larastan level 9, PHPUnit (unit + Testbench feature tests)
```

No test reaches Prembly: every HTTP call is faked and stray requests fail the test. The fixtures in `tests/Fixtures/PremblyResponses.php` are shaped on Prembly's documented samples (read 2026-11-27); field names follow the documentation and the values are invented. Prembly's sandbox returns fixed samples whatever is sent, so real failure paths can only be confirmed in a controlled live test. Prembly has confirmed that sandbox calls do **not** appear on the Prembly Report Portal: validate against the documentation, faked responses and these tests, not the portal.

## Known gaps in Prembly's documentation

These are open with Prembly. The package doesn't guess:

1. The face-match confidence scale for `bvn_w_face` / `nin_w_face`, and what `face_data.status` and `face_data.response_code` mean (see above).
2. Two pages disagree on response codes `03`/`04` and their HTTP statuses. Both are handled: `03` alone is `NoWallet`, and any HTTP 402 (including `03` on a face channel) is `InsufficientFunds`; both need attention.
3. No validation-error body (HTTP 400) is documented.
4. `verification.status` `PENDING` ("failed internally and will be retried") appears in the guides without saying when it occurs on direct calls or how the result arrives. The package doesn't read `verification.status`: a `00` with usable data is `Success` whatever it says, and `providerReference` is kept for reconciliation.
5. `is_sandbox` (sent by the sandbox) is not read: use `isLive()` (the key prefix) to tell sandbox from live.
6. Which channels bill a `01` not-found answer.
7. The values `watchListed` can take: only `"False"` is shown. A missing or empty value is not a mark; anything else not clearly negative is.

Since answered: `nin_basic` and `nin_level_2` both return names and the date of birth (their documented schemas); the sandbox accepts and echoes `metadata` on `bvn_basic`, `nin_level_2`, `liveliness_check` and `bvn_w_face`.

## License

MIT. See [LICENSE](LICENSE).
