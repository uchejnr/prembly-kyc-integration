<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Result;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Result\Billing;

final class BillingTest extends TestCase
{
    public function test_the_documented_billing_info_is_read_exactly(): void
    {
        $billing = Billing::fromBillingInfo(['was_charged' => true, 'amount' => '100.00', 'currency' => 'NGN']);

        $this->assertTrue($billing->wasCharged);
        $this->assertSame(10000, $billing->amountMinor);
        $this->assertSame('NGN', $billing->currency);
        $this->assertTrue($billing->isKnown());
    }

    public function test_not_charged_is_known_and_distinct_from_unknown(): void
    {
        $free = Billing::fromBillingInfo(['was_charged' => false, 'amount' => '0.00', 'currency' => 'NGN']);

        $this->assertFalse($free->wasCharged);
        $this->assertTrue($free->isKnown());
        $this->assertSame(0, $free->amountMinor);
    }

    /** @return array<string, array{mixed}> */
    public static function unknownCharge(): array
    {
        return [
            'no billing_info' => [null],
            'billing_info not an object' => ['charged'],
            'was_charged missing' => [['amount' => '100.00']],
            'was_charged as text' => [['was_charged' => 'true']],
            'was_charged as 1' => [['was_charged' => 1]],
            'was_charged null' => [['was_charged' => null]],
        ];
    }

    /** An unknown charge is never treated as charged or as free. */
    #[DataProvider('unknownCharge')]
    public function test_anything_but_a_boolean_leaves_the_charge_unknown(mixed $info): void
    {
        $billing = Billing::fromBillingInfo($info);

        $this->assertNull($billing->wasCharged);
        $this->assertFalse($billing->isKnown());
    }

    /** @return array<string, array{mixed, ?int}> */
    public static function amounts(): array
    {
        return [
            'two decimals' => ['100.00', 10000],
            'one decimal' => ['100.5', 10050],
            'no decimals' => ['150', 15000],
            'zero' => ['0.00', 0],
            'kobo only' => ['0.07', 7],
            'surrounding spaces' => [' 25.50 ', 2550],
            'integer naira' => [100, 10000],
            'large' => ['999999999999999.99', 99999999999999999],
            'three decimals' => ['1.005', null],
            'thousands separator' => ['1,000.00', null],
            'negative' => ['-100.00', null],
            'negative integer' => [-100, null],
            'float' => [100.0, null],
            'currency symbol' => ['₦100', null],
            'placeholder text' => ['string', null],
            'empty' => ['', null],
            'missing' => [null, null],
        ];
    }

    /** Amounts are parsed from text, never through floating point. */
    #[DataProvider('amounts')]
    public function test_amounts_become_minor_units(mixed $amount, ?int $minor): void
    {
        $this->assertSame($minor, Billing::fromBillingInfo(['was_charged' => true, 'amount' => $amount])->amountMinor);
    }

    public function test_only_iso_currency_codes_are_kept(): void
    {
        $this->assertSame('USD', Billing::fromBillingInfo(['currency' => 'USD'])->currency);
        $this->assertNull(Billing::fromBillingInfo(['currency' => 'ngn'])->currency);
        $this->assertNull(Billing::fromBillingInfo(['currency' => 'NAIRA'])->currency);
    }
}
