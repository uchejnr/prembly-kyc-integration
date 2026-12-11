<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/** Out-of-range values give null, so a value on the wrong scale can never pass. */
enum ConfidenceScale: string
{
    /** 0 to 1 (0.9 = 90 %). */
    case Fraction = 'fraction';
    /** 0 to 100 (90 = 90 %). */
    case Percent = 'percent';

    public function toBasisPoints(string $decimal): ?int
    {
        if (preg_match('/\A[0-9]{1,3}(?:\.[0-9]{1,12})?\z/', $decimal) !== 1) {
            return null;
        }
        $value = (float) $decimal;
        $max = $this === self::Fraction ? 1.0 : 100.0;
        if ($value > $max) {
            return null;
        }

        return (int) round($value * ($this === self::Fraction ? 10000 : 100));
    }
}
