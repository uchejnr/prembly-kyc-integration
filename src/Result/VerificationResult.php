<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/**
 * What every result shares: the final status and every HTTP attempt made
 * for it, retries included, in order. Billing is per attempt (each attempt
 * may be charged on its own), so callers account for every attempt.
 */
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

    /** Prembly performed the check (`00`) and its content was usable. */
    public function succeeded(): bool
    {
        return $this->status === ProviderStatus::Success;
    }
}
