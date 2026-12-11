<?php

declare(strict_types=1);

namespace PremblyKyc\Input;

use PremblyKyc\Exception\InvalidInput;
use SensitiveParameter;

/**
 * A BVN or NIN: exactly 11 ASCII digits, nothing else (no spaces, signs or
 * Unicode digits). Checked on construction, before any request, so a
 * malformed number never reaches Prembly or costs a credit. The value is
 * hidden from stack traces and debug output.
 */
final class IdentityNumber
{
    private function __construct(
        public readonly IdentityType $type,
        #[SensitiveParameter] private readonly string $digits,
    ) {}

    public static function bvn(#[SensitiveParameter] string $value): self
    {
        return self::of(IdentityType::Bvn, $value);
    }

    public static function nin(#[SensitiveParameter] string $value): self
    {
        return self::of(IdentityType::Nin, $value);
    }

    public static function of(IdentityType $type, #[SensitiveParameter] string $value): self
    {
        if (! self::isValid($value)) {
            throw new InvalidInput("A {$type->label()} must be exactly 11 digits.");
        }

        return new self($type, $value);
    }

    /** Exactly 11 ASCII digits. */
    public static function isValid(#[SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[0-9]{11}\z/', $value) === 1;
    }

    /** The digits, for the request body only. */
    public function digits(): string
    {
        return $this->digits;
    }

    /** @return array{type: string, number: string} */
    public function __debugInfo(): array
    {
        return ['type' => $this->type->value, 'number' => '[redacted]'];
    }

    /** @return array<never, never> */
    public function __serialize(): array
    {
        throw new InvalidInput('Identity numbers cannot be serialised.');
    }
}
