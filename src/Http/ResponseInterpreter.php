<?php

declare(strict_types=1);

namespace PremblyKyc\Http;

use PremblyKyc\Result\Billing;
use PremblyKyc\Result\Operation;
use PremblyKyc\Result\ProviderStatus;

/**
 * Turns one HTTP answer into a ProviderStatus, following Prembly's error
 * reference (https://docs.prembly.com/api-reference/errors): account and
 * throttling statuses first, then the `response_code`, then the HTTP status.
 * Only the envelope is read here; the channel's data is read by its parser.
 *
 * @internal
 */
final class ResponseInterpreter
{
    private const array CODES = [
        '00' => ProviderStatus::Success,
        '01' => ProviderStatus::NotFound,
        '02' => ProviderStatus::SourceUnavailable,
        '03' => ProviderStatus::NoWallet,
        '04' => ProviderStatus::InsufficientFunds,
        '05' => ProviderStatus::InvalidRequest,
        '06' => ProviderStatus::PartialMatch,
        '07' => ProviderStatus::Blocked,
        '08' => ProviderStatus::AlreadyVerified,
        '99' => ProviderStatus::ProviderError,
    ];

    /** @param  array<array-key, mixed>|null  $body */
    public static function status(Operation $operation, int $httpStatus, ?array $body): ProviderStatus
    {
        $code = self::responseCode($body);

        return match (true) {
            $httpStatus === 401 => ProviderStatus::Unauthorized,
            $httpStatus === 403 => ProviderStatus::Forbidden,
            $httpStatus === 429 => ProviderStatus::RateLimited,
            $httpStatus === 402 => ProviderStatus::InsufficientFunds,
            $httpStatus === 422 && $operation->isBiometric() => ProviderStatus::FaceNotAccepted,
            // A success needs HTTP 200 and `status: true` as well as `00`.
            $code === '00' => $httpStatus === 200 && ($body['status'] ?? null) === true ? ProviderStatus::Success : ProviderStatus::Malformed,
            $code !== null => self::CODES[$code] ?? ProviderStatus::ProviderError,
            $httpStatus === 400, $httpStatus === 422 => ProviderStatus::InvalidRequest,
            $httpStatus === 503 => ProviderStatus::ServiceUnavailable,
            $httpStatus === 200 => ProviderStatus::Malformed,
            default => ProviderStatus::ProviderError,
        };
    }

    /** @param  array<array-key, mixed>|null  $body */
    public static function responseCode(?array $body): ?string
    {
        $code = $body['response_code'] ?? null;

        return is_string($code) && preg_match('/\A[0-9]{2}\z/', $code) === 1 ? $code : null;
    }

    /** @param  array<array-key, mixed>|null  $body */
    public static function billing(?array $body): Billing
    {
        return $body === null ? Billing::unknown() : Billing::fromBillingInfo($body['billing_info'] ?? null);
    }

    /** @param  array<array-key, mixed>|null  $body */
    public static function reference(?array $body): ?string
    {
        $verification = $body['verification'] ?? null;
        $reference = is_array($verification) ? ($verification['reference'] ?? null) : null;

        return is_string($reference) && preg_match('/\A[A-Za-z0-9_.\-]{1,100}\z/', $reference) === 1 ? $reference : null;
    }

    /**
     * A 429's `errors.wait_seconds`, when given.
     *
     * @param  array<array-key, mixed>|null  $body
     */
    public static function waitSeconds(?array $body): ?int
    {
        $errors = $body['errors'] ?? null;
        $wait = is_array($errors) ? ($errors['wait_seconds'] ?? null) : null;

        return is_int($wait) && $wait >= 0 ? $wait : null;
    }
}
