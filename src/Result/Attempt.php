<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

use DateTimeImmutable;

/**
 * One HTTP attempt and what Prembly said about it. It holds no identity
 * data, image or response body, so it is safe to store and log.
 */
final readonly class Attempt
{
    public function __construct(
        public Operation $operation,
        public int $number,
        public ?string $checkId,
        public ProviderStatus $status,
        /** Null when no HTTP response arrived. */
        public ?int $httpStatus,
        /** Prembly's two-digit `response_code`, when present. */
        public ?string $responseCode,
        public Billing $billing,
        /** Prembly's `verification.reference`, when present. */
        public ?string $providerReference,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $finishedAt,
        public int $durationMs,
    ) {}
}
