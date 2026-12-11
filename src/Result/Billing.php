<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/**
 * Prembly's `billing_info` for one attempt, exactly as reported. `wasCharged`
 * is null when Prembly didn't say (no answer, or no readable billing
 * information): unknown is never assumed to be charged or free. The amount
 * is in minor units (kobo for NGN), parsed from Prembly's decimal string
 * without floating point.
 */
final readonly class Billing
{
    public function __construct(
        public ?bool $wasCharged,
        public ?int $amountMinor = null,
        public ?string $currency = null,
    ) {}

    public static function unknown(): self
    {
        return new self(null);
    }

    public static function fromBillingInfo(mixed $info): self
    {
        if (! is_array($info)) {
            return self::unknown();
        }
        $charged = $info['was_charged'] ?? null;
        $currency = $info['currency'] ?? null;

        return new self(
            is_bool($charged) ? $charged : null,
            self::minorUnits($info['amount'] ?? null),
            is_string($currency) && preg_match('/\A[A-Z]{3}\z/', $currency) === 1 ? $currency : null,
        );
    }

    public function isKnown(): bool
    {
        return $this->wasCharged !== null;
    }

    /** "100.00" → 10000; "100" → 10000; 100 → 10000; anything else → null. */
    private static function minorUnits(mixed $amount): ?int
    {
        if (is_int($amount)) {
            return $amount >= 0 && $amount <= intdiv(PHP_INT_MAX, 100) ? $amount * 100 : null;
        }
        if (! is_string($amount) || preg_match('/\A([0-9]{1,15})(?:\.([0-9]{1,2}))?\z/', trim($amount), $match) !== 1) {
            return null;
        }

        return (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');
    }
}
