<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Http\DataReader;

final class DataReaderTest extends TestCase
{
    public function test_the_first_usable_name_wins_and_spacing_is_normalised(): void
    {
        $data = ['firstName' => '  ', 'firstname' => "  Ada \t Eze  ", 'first_name' => 'Ignored'];

        $this->assertSame('Ada Eze', DataReader::name($data, ['firstName', 'firstname', 'first_name']));
    }

    /** @return array<string, array{mixed}> */
    public static function unusableNames(): array
    {
        return [
            'missing' => [null],
            'number' => [123],
            'empty' => [''],
            'blank' => ["  \n "],
            'control character' => ["Ada\x07"],
            'too long' => [str_repeat('a', 101)],
            'array' => [['Ada']],
        ];
    }

    #[DataProvider('unusableNames')]
    public function test_unusable_names_are_absent(mixed $value): void
    {
        $this->assertNull(DataReader::name(['firstName' => $value], ['firstName']));
    }

    /** @return array<string, array{mixed, bool}> */
    public static function flags(): array
    {
        return [
            'missing' => [null, false],
            'documented text' => ['False', false],
            'padded no' => [' NO ', false],
            'empty' => ['', false],
            'false' => [false, false],
            'zero' => [0, false],
            'True text' => ['True', true],
            'yes' => ['YES', true],
            'true' => [true, true],
            'one' => [1, true],
            'unknown text' => ['under review', true],
            'unexpected type' => [['x'], true],
        ];
    }

    #[DataProvider('flags')]
    public function test_only_a_clearly_negative_value_is_not_a_flag(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, DataReader::flagged($value));
    }

    public function test_accented_names_are_kept(): void
    {
        $this->assertSame('Ọlá Àdìsá', DataReader::name(['n' => 'Ọlá Àdìsá'], ['n']));
    }

    /** @return array<string, array{string, ?string}> */
    public static function dates(): array
    {
        return [
            'ISO' => ['1990-01-31', '1990-01-31'],
            'day-month-year' => ['31-01-1990', '1990-01-31'],
            'day-short month-year' => ['31-Jan-1990', '1990-01-31'],
            'short month in capitals' => ['31-JAN-1990', '1990-01-31'],
            'slashes' => ['31/01/1990', '1990-01-31'],
            'year first with slashes' => ['1990/01/31', '1990-01-31'],
            'impossible date' => ['1990-02-31', null],
            'impossible day-month' => ['31-02-1990', null],
            'month-day order' => ['01-31-1990', null],
            'with a time' => ['1990-01-31 00:00:00', null],
            'free text' => ['January 31, 1990', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('dates')]
    public function test_dates_must_round_trip_exactly(string $value, ?string $expected): void
    {
        $this->assertSame($expected, DataReader::date(['d' => $value], ['d']));
    }

    /** @return array<string, array{mixed, ?string}> */
    public static function decimals(): array
    {
        return [
            'integer' => [100, '100'],
            'zero' => [0, '0'],
            'float zero' => [0.0, '0'],
            'percentage' => [99.99, '99.99'],
            'fraction' => [0.0404, '0.0404'],
            'documented bvn_w_face sample' => [0.040414428711, '0.040414428711'],
            'documented nin_w_face sample' => [99.98046875, '99.98046875'],
            'small' => [0.0000001, '0.0000001'],
            'twelve decimals at most' => [0.12345678901249, '0.123456789012'],
            'below twelve decimals' => [0.0000000000001, '0'],
            'negative' => [-1, null],
            'negative float' => [-0.5, null],
            'infinite' => [INF, null],
            'not a number' => [NAN, null],
            'numeric text' => ['99.9', null],
            'missing' => [null, null],
        ];
    }

    #[DataProvider('decimals')]
    public function test_numbers_become_plain_decimal_text(mixed $value, ?string $expected): void
    {
        $this->assertSame($expected, DataReader::decimal($value));
    }
}
