<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Input;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Exception\InvalidInput;
use PremblyKyc\Input\IdentityNumber;
use PremblyKyc\Input\IdentityType;

final class IdentityNumberTest extends TestCase
{
    public function test_eleven_ascii_digits_are_accepted_for_both_types(): void
    {
        $bvn = IdentityNumber::bvn('22212345678');
        $nin = IdentityNumber::nin('01234567890');

        $this->assertSame(IdentityType::Bvn, $bvn->type);
        $this->assertSame('22212345678', $bvn->digits());
        $this->assertSame(IdentityType::Nin, $nin->type);
        $this->assertSame('01234567890', $nin->digits(), 'A leading zero is kept.');
    }

    /** @return array<string, array{string}> */
    public static function malformed(): array
    {
        return [
            'empty' => [''],
            'ten digits' => ['2221234567'],
            'twelve digits' => ['222123456789'],
            'a letter' => ['2221234567a'],
            'leading space' => [' 22212345678'],
            'trailing space' => ['22212345678 '],
            'inner space' => ['22212 345678'],
            'trailing newline' => ["22212345678\n"],
            'sign' => ['+2221234567'],
            'negative' => ['-2221234567'],
            'decimal point' => ['2221234567.'],
            'full-width digits' => ['２２２１２３４５６７８'],
            'Arabic-Indic digits' => ['٢٢٢١٢٣٤٥٦٧٨'],
            'null byte' => ["2221234567\0"],
            'scientific notation' => ['2.221234e10'],
        ];
    }

    #[DataProvider('malformed')]
    public function test_anything_else_is_refused_without_echoing_the_value(string $value): void
    {
        foreach (IdentityType::cases() as $type) {
            $this->assertFalse(IdentityNumber::isValid($value));
            try {
                IdentityNumber::of($type, $value);
                $this->fail('A malformed number was accepted.');
            } catch (InvalidInput $exception) {
                $this->assertSame("A {$type->label()} must be exactly 11 digits.", $exception->getMessage());
            }
        }
    }

    public function test_the_number_is_hidden_from_debug_output(): void
    {
        $number = IdentityNumber::bvn('22212345678');

        $dumped = print_r($number, true);
        ob_start();
        var_dump($number);
        $dumped .= (string) ob_get_clean();

        $this->assertStringNotContainsString('22212345678', $dumped);
        $this->assertStringContainsString('[redacted]', $dumped);
    }

    public function test_it_cannot_be_serialised(): void
    {
        $this->expectException(InvalidInput::class);
        serialize(IdentityNumber::nin('12345678901'));
    }

    public function test_the_number_is_hidden_from_stack_traces(): void
    {
        try {
            IdentityNumber::bvn('2221234567x');
            $this->fail('A malformed number was accepted.');
        } catch (InvalidInput $exception) {
            $this->assertStringNotContainsString('2221234567x', $exception->getTraceAsString());
        }
    }
}
