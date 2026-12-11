<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Result;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Result\ConfidenceScale;

final class ConfidenceScaleTest extends TestCase
{
    /** @return array<string, array{ConfidenceScale, string, ?int}> */
    public static function values(): array
    {
        return [
            'fraction 0.9' => [ConfidenceScale::Fraction, '0.9', 9000],
            'fraction 1' => [ConfidenceScale::Fraction, '1', 10000],
            'fraction 0' => [ConfidenceScale::Fraction, '0', 0],
            'fraction 0.0404 (bvn_w_face sample)' => [ConfidenceScale::Fraction, '0.0404', 404],
            'fraction 0.99999 rounds' => [ConfidenceScale::Fraction, '0.99999', 10000],
            'fraction above 1 is not a fraction' => [ConfidenceScale::Fraction, '99.98', null],
            'percent 99.98 (nin_w_face sample)' => [ConfidenceScale::Percent, '99.98', 9998],
            'percent 90' => [ConfidenceScale::Percent, '90', 9000],
            'percent 100' => [ConfidenceScale::Percent, '100', 10000],
            'percent 0.0404 is tiny' => [ConfidenceScale::Percent, '0.0404', 4],
            'percent above 100' => [ConfidenceScale::Percent, '100.5', null],
            'negative' => [ConfidenceScale::Percent, '-1', null],
            'exponent' => [ConfidenceScale::Fraction, '1e-3', null],
            'text' => [ConfidenceScale::Percent, 'high', null],
            'empty' => [ConfidenceScale::Percent, '', null],
        ];
    }

    #[DataProvider('values')]
    public function test_conversion_to_basis_points(ConfidenceScale $scale, string $decimal, ?int $points): void
    {
        $this->assertSame($points, $scale->toBasisPoints($decimal));
    }
}
