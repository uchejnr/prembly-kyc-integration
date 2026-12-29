<?php

declare(strict_types=1);

namespace PremblyKyc\Http;

use DateTimeImmutable;

/**
 * BVN channels use camelCase keys and NIN channels lower case; anything
 * unexpected is treated as absent.
 *
 * @internal
 */
final class DataReader
{
    private const int MAX_NAME_LENGTH = 100;

    // Each format must round-trip exactly, so 31-02-1990 isn't read as a March date.
    private const array DATE_FORMATS = ['Y-m-d', 'd-m-Y', 'd-M-Y', 'd/m/Y', 'Y/m/d'];

    /**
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

    /**
     * `watchListed` is documented only as the text "False". A missing or empty
     * value is not a flag; any value not clearly negative is, so an unknown
     * spelling is never mistaken for a clean record.
     */
    public static function flagged(mixed $value): bool
    {
        return match (true) {
            $value === null, $value === false, $value === 0 => false,
            is_string($value) => ! in_array(strtolower(trim($value)), ['', 'false', 'no', 'n', '0'], true),
            default => true,
        };
    }

    // Plain decimal text to 12 places, the precision ConfidenceScale reads.
    public static function decimal(mixed $value): ?string
    {
        if (is_int($value)) {
            return $value >= 0 ? (string) $value : null;
        }
        if (! is_float($value) || ! is_finite($value) || $value < 0) {
            return null;
        }

        return rtrim(rtrim(sprintf('%.12F', $value), '0'), '.');
    }

    /** @return array<array-key, mixed> */
    public static function object(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
