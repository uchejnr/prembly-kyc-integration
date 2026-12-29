# Changelog

All notable changes to this package are recorded here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.1] - 2026-12-29

### Added

- `PREMBLY_BVN_CHANNEL` (`bvn_channel`, `ClientOptions::$bvnChannel`): `verifyBvn` can use the standard `bvn` channel. The default stays `bvn_basic`.
- An identity record marked `watchListed` gives `Blocked` instead of `Success`, without names. A value that isn't clearly negative counts as marked.

## [0.1.0] - 2026-12-11

### Added

- `PremblyClient` with `verifyBvn` (`bvn_basic`), `verifyNin` (`nin_level_2` or `nin_basic`), `checkLiveness` (`liveliness_check`), `matchFaceToBvn` (`bvn_w_face`), `matchFaceToNin` (`nin_w_face`) and `compareFaces` (`image_comparison`).
- Validated inputs: `IdentityNumber` (exactly 11 ASCII digits), `FaceImage` (JPEG/PNG by signature, size-capped), `RequestContext` (safe check id and metadata).
- Normalised results: `ProviderStatus`, `IdentityResult`, `LivenessResult`, `FaceMatchResult`, `ConfidenceScale`, and per-attempt `Attempt` with `Billing` (unknown charges stay unknown; amounts in minor units).
- Retries only for answers Prembly documents as not processed; never after a timeout, `99` or 500.
- `RequestObserver` hooks before and after every HTTP attempt.
- `PremblyServiceProvider` and `config/prembly.php`, reading credentials only from the application's environment.
- Unit and Testbench feature tests; Pint and Larastan level 9.
- `docs/INTEGRATION.md`: adopting the package in a Laravel application (credentials, the adapter, recording every attempt, paid-call protection, monitoring, time limits, testing, a security checklist).
- Tests pinning loosely documented and infrastructure answer shapes: `verification.status` `PENDING`, the sandbox billing shape (`is_sandbox`, `amount: 0`), an amount sent as a JSON decimal, `03` with HTTP 402 on a face channel, HTML 502/504 pages, an empty 200 and a `00` without usable data.

### Changed

- Requires `guzzlehttp/guzzle` `^8.6.4` (was `^8.0`), above the Guzzle 8 security advisories fixed in 8.6.1 and 8.6.4.
- Prepared for public release: application-specific examples, names and plans removed from the documentation, comments and tests; installation from Packagist or the public GitHub repository; an independence notice (not affiliated with Prembly); private vulnerability reporting through GitHub.
- Licensed under MIT (was proprietary).
- `reportedConfidence` keeps up to 12 decimal places (was 6), so Prembly's documented `bvn_w_face` sample `0.040414428711` is no longer shortened and very small values no longer read as `0`.
- `config/prembly.php` no longer casts numeric settings with `(int)`: a malformed value such as `PREMBLY_TIMEOUT_SECONDS=20s` is now refused by `ClientOptions` instead of silently becoming `20`.
- `composer.json`: `homepage` and `support` links.
- README: known documentation gaps updated (`PENDING`, `is_sandbox`, billing of `01`; NIN names and `metadata` answered), and a note that sandbox calls don't appear on Prembly's Report Portal.
