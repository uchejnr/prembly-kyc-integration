<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

final readonly class LivenessResult extends VerificationResult
{
    /** @param  non-empty-list<Attempt>  $attempts */
    public function __construct(
        ProviderStatus $status,
        array $attempts,
        public ?int $confidenceBasisPoints = null,
        public ?string $reportedConfidence = null,
    ) {
        parent::__construct($status, $attempts);
    }
}
