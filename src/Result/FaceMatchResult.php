<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/**
 * A face compared with the photo on a BVN or NIN record, or with another
 * image. `matched` is Prembly's own verdict (`face_data.status`), when it
 * gives one. The confidence is kept exactly as Prembly sent it, because its
 * scale isn't documented consistently (samples show 0.04 and 99.98): convert
 * it with `confidenceBasisPoints()` only once the scale is confirmed. The
 * registry photo and record details are never read or kept.
 */
final readonly class FaceMatchResult extends VerificationResult
{
    /** @param  non-empty-list<Attempt>  $attempts */
    public function __construct(
        ProviderStatus $status,
        array $attempts,
        public ?bool $matched = null,
        /** The number Prembly sent, as decimal text. */
        public ?string $reportedConfidence = null,
        /** `face_data.response_code`, when present. */
        public ?string $faceResponseCode = null,
    ) {
        parent::__construct($status, $attempts);
    }

    /** The confidence in basis points under a confirmed scale, or null when absent or out of range. */
    public function confidenceBasisPoints(ConfidenceScale $scale): ?int
    {
        return $this->reportedConfidence === null ? null : $scale->toBasisPoints($this->reportedConfidence);
    }
}
