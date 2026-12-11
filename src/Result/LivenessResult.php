<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/**
 * Passive liveness on one image. On success the confidence is given in
 * basis points (0–10000, so 9000 = 90 %), from Prembly's
 * `confidence_in_percentage` (or `confidence` as a 0–1 fraction when only
 * that is present). The package doesn't decide pass or fail: compare the
 * basis points with the application's own thresholds.
 */
final readonly class LivenessResult extends VerificationResult
{
    /** @param  non-empty-list<Attempt>  $attempts */
    public function __construct(
        ProviderStatus $status,
        array $attempts,
        public ?int $confidenceBasisPoints = null,
        /** The number Prembly sent, as decimal text, for audit. */
        public ?string $reportedConfidence = null,
    ) {
        parent::__construct($status, $attempts);
    }
}
