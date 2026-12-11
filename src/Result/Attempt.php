<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

use DateTimeImmutable;

/** Holds no identity data, image or response body, so it is safe to store. */
final readonly class Attempt
{
    public function __construct(
        public Operation $operation,
        public int $number,
        public ?string $checkId,
        public ProviderStatus $status,
        public ?int $httpStatus,
        public ?string $responseCode,
        public Billing $billing,
        public ?string $providerReference,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $finishedAt,
        public int $durationMs,
    ) {}
}
