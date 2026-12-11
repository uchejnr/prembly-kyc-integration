<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

final readonly class IdentityResult extends VerificationResult
{
    /** @param  non-empty-list<Attempt>  $attempts */
    public function __construct(
        ProviderStatus $status,
        array $attempts,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $middleName = null,
        /** Y-m-d */
        public ?string $dateOfBirth = null,
    ) {
        parent::__construct($status, $attempts);
    }
}
