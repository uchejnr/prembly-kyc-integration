<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/**
 * The registered identity behind a BVN or NIN. Names and the date of birth
 * are set only on success. Nothing else from Prembly's record (photo, phone
 * numbers, address) is read or kept.
 */
final readonly class IdentityResult extends VerificationResult
{
    /** @param  non-empty-list<Attempt>  $attempts */
    public function __construct(
        ProviderStatus $status,
        array $attempts,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $middleName = null,
        /** `Y-m-d`, or null when Prembly gave none or an unreadable date. */
        public ?string $dateOfBirth = null,
    ) {
        parent::__construct($status, $attempts);
    }
}
