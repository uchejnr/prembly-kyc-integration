<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/**
 * Prembly doesn't document the confidence scale consistently (its samples
 * show 0.04 and 99.98), so the value is kept as sent. Convert it only once
 * the scale is confirmed.
 */
final readonly class FaceMatchResult extends VerificationResult
{
    /** @param  non-empty-list<Attempt>  $attempts */
    public function __construct(
        ProviderStatus $status,
        array $attempts,
        public ?bool $matched = null,
        public ?string $reportedConfidence = null,
        public ?string $faceResponseCode = null,
    ) {
        parent::__construct($status, $attempts);
    }

    public function confidenceBasisPoints(ConfidenceScale $scale): ?int
    {
        return $this->reportedConfidence === null ? null : $scale->toBasisPoints($this->reportedConfidence);
    }
}
