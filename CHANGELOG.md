# Changelog

All notable changes to this package are recorded here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `PremblyClient` with `verifyBvn` (`bvn_basic`), `verifyNin` (`nin_level_2` or `nin_basic`), `checkLiveness` (`liveliness_check`), `matchFaceToBvn` (`bvn_w_face`), `matchFaceToNin` (`nin_w_face`) and `compareFaces` (`image_comparison`).
- Validated inputs: `IdentityNumber` (exactly 11 ASCII digits), `FaceImage` (JPEG/PNG by signature, size-capped), `RequestContext` (safe check id and metadata).
- Normalised results: `ProviderStatus`, `IdentityResult`, `LivenessResult`, `FaceMatchResult`, `ConfidenceScale`, and per-attempt `Attempt` with `Billing` (unknown charges stay unknown; amounts in minor units).
- Retries only for answers Prembly documents as not processed; never after a timeout, `99` or 500.
- `RequestObserver` hooks before and after every HTTP attempt.
- `PremblyServiceProvider` and `config/prembly.php`, reading credentials only from the application's environment.
- Unit and Testbench feature tests; Pint and Larastan level 9.
- `docs/INTEGRATION.md` (adopting the package in an application) and `docs/QUICKPADI.md` (QuickPadi's adoption plan).
- Tests pinning loosely documented and infrastructure answer shapes: `verification.status` `PENDING`, the sandbox billing shape (`is_sandbox`, `amount: 0`), an amount sent as a JSON decimal, `03` with HTTP 402 on a face channel, HTML 502/504 pages, an empty 200 and a `00` without usable data.

### Changed

- Requires `guzzlehttp/guzzle` `^8.6.4` (was `^8.0`), above the Guzzle 8 security advisories fixed in 8.6.1 and 8.6.4.

- README: known documentation gaps updated (`PENDING`, `is_sandbox`, billing of `01`; NIN names and `metadata` answered), and a note that sandbox calls don't appear on Prembly's Report Portal.
