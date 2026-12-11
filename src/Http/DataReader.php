<?php

declare(strict_types=1);

namespace PremblyKyc\Http;

use DateTimeImmutable;

/**
 * Reads only the fields a result needs from a channel's `data`, in the
 * spellings Prembly's channels use (camelCase on BVN, lower case on NIN).
 * Values are checked strictly: anything unexpected is treated as absent.
 *
 * @internal
 */
final class DataReader
{
    private const int MAX_NAME_LENGTH = 100;

    /** Date formats seen on identity records; each must round-trip exactly. */
    private const array DATE_FORMATS = ['Y-m-d', 'd-m-Y', 'd-M-Y', 'd/m/Y', 'Y/m/d'];

    /**
     * The first usable name among the keys.
     *
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $keys
     */
    public static function name(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (! is_string($value)) {
                continue;
            }
            $name = trim((string) preg_replace('/\s+/u', ' ', $value));
            if ($name !== '' && mb_strlen($name) <= self::MAX_NAME_LENGTH && preg_match('/\p{C}/u', $name) !== 1) {
                return $name;
            }
        }

        return null;
    }

    /**
     * The first readable date among the keys, as `Y-m-d`.
     *
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $keys
     */
    public static function date(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;
            if (! is_string($value)) {
                continue;
            }
            $value = trim($value);
            foreach (self::DATE_FORMATS as $format) {
                $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
                if ($date !== false && strcasecmp($date->format($format), $value) === 0) {
                    return $date->format('Y-m-d');
                }
            }
        }

        return null;
    }

    /** A non-negative, finite number as plain decimal text ("99.99", "0.0404", "100"). */
    public static function decimal(mixed $value): ?string
    {
        if (is_int($value)) {
            return $value >= 0 ? (string) $value : null;
        }
        if (! is_float($value) || ! is_finite($value) || $value < 0) {
            return null;
        }
        $text = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

        return $text === '' ? '0' : $text;
    }

    /** @return array<array-key, mixed> */
    public static function object(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
