<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/**
 * What one Prembly answer means, normalised from its `response_code` and
 * HTTP status (https://docs.prembly.com/api-reference/errors). Prembly
 * reports most outcomes with HTTP 200, so the response code decides. The
 * package never decides whether a person passes: that is the application's
 * policy.
 */
enum ProviderStatus: string
{
    /** `00`: the check was performed; the result's data says what was found. */
    case Success = 'success';
    /** `01`: no record for this number. Don't retry the same number. */
    case NotFound = 'not_found';
    /** `02`: the identity source is down. Not processed; retry later. */
    case SourceUnavailable = 'source_unavailable';
    /** `03`: the organisation has no wallet (also a low balance on some channels). */
    case NoWallet = 'no_wallet';
    /** `04` or HTTP 402: the wallet balance is too low. */
    case InsufficientFunds = 'insufficient_funds';
    /** `05` or HTTP 400: Prembly refused the request as invalid. */
    case InvalidRequest = 'invalid_request';
    /** `06`: combined checks only, some passed and some failed. */
    case PartialMatch = 'partial_match';
    /** `07`: the BVN is blocked or watchlisted. Don't retry the same number. */
    case Blocked = 'blocked';
    /** `08`: verified recently (only when duplicate prevention is on). */
    case AlreadyVerified = 'already_verified';
    /** HTTP 422 on a biometric channel: no usable face, or liveness failed. */
    case FaceNotAccepted = 'face_not_accepted';
    /** HTTP 401: missing or wrong key, or inactive organisation. */
    case Unauthorized = 'unauthorized';
    /** HTTP 403: organisation not verified, or the server's IP isn't whitelisted. */
    case Forbidden = 'forbidden';
    /** HTTP 429: throttled. */
    case RateLimited = 'rate_limited';
    /** HTTP 503: a service Prembly depends on is down. Not processed. */
    case ServiceUnavailable = 'service_unavailable';
    /** `99`, HTTP 500 or another unexpected status: the outcome is unknown. */
    case ProviderError = 'provider_error';
    /** A 200 whose content can't be used. */
    case Malformed = 'malformed';
    /** The request never left (DNS or connection refused): nothing was processed. */
    case Unreachable = 'unreachable';
    /** Sent, but no answer arrived in time: it may have been processed and charged. */
    case Timeout = 'timeout';

    /** A definite answer about the person or the number, which retrying won't change. */
    public function isDefinitive(): bool
    {
        return match ($this) {
            self::Success, self::NotFound, self::Blocked, self::FaceNotAccepted => true,
            default => false,
        };
    }

    /**
     * Prembly documents the request as not processed, so a retry can't be a
     * second charge. A timeout, `99` or 500 is never retried: Prembly may
     * already have processed (and charged) it.
     */
    public function isRetryable(): bool
    {
        return match ($this) {
            self::SourceUnavailable, self::RateLimited, self::ServiceUnavailable, self::Unreachable => true,
            default => false,
        };
    }

    /** Credentials, wallet or account set-up: staff must act. */
    public function needsAttention(): bool
    {
        return match ($this) {
            self::NoWallet, self::InsufficientFunds, self::Unauthorized, self::Forbidden => true,
            default => false,
        };
    }

    /** Whether Prembly answered at all (any HTTP response). */
    public function wasAnswered(): bool
    {
        return $this !== self::Unreachable && $this !== self::Timeout;
    }
}
