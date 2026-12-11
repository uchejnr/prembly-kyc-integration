<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/** Each attempt may be billed separately, so account for all of them, not just the last. */
abstract readonly class VerificationResult
{
    /** @param  non-empty-list<Attempt>  $attempts */
    public function __construct(
        public ProviderStatus $status,
        public array $attempts,
    ) {}

    public function lastAttempt(): Attempt
    {
        return $this->attempts[array_key_last($this->attempts)];
    }

    public function succeeded(): bool
    {
        return $this->status === ProviderStatus::Success;
    }
}
