<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/** @see https://docs.prembly.com/api-reference/errors */
enum ProviderStatus: string
{
    /** `00` */
    case Success = 'success';
    /** `01` */
    case NotFound = 'not_found';
    /** `02`: the identity source is down; not processed. */
    case SourceUnavailable = 'source_unavailable';
    /** `03` (some channels also use it for a low balance) */
    case NoWallet = 'no_wallet';
    /** `04` or HTTP 402 */
    case InsufficientFunds = 'insufficient_funds';
    /** `05` or HTTP 400 */
    case InvalidRequest = 'invalid_request';
    /** `06`, combined checks only */
    case PartialMatch = 'partial_match';
    /** `07`, or a BVN record marked `watchListed`: blocked or watchlisted */
    case Blocked = 'blocked';
    /** `08`, only when duplicate prevention is on */
    case AlreadyVerified = 'already_verified';
    /** HTTP 422 on a face channel: no usable face, or liveness failed. */
    case FaceNotAccepted = 'face_not_accepted';
    case Unauthorized = 'unauthorized';
    /** HTTP 403: account not verified, or the server's IP isn't whitelisted. */
    case Forbidden = 'forbidden';
    case RateLimited = 'rate_limited';
    /** HTTP 503; not processed. */
    case ServiceUnavailable = 'service_unavailable';
    /** `99`, HTTP 500 or any other unexpected answer; the outcome is unknown. */
    case ProviderError = 'provider_error';
    case Malformed = 'malformed';
    /** No connection was made, so nothing was sent. */
    case Unreachable = 'unreachable';
    /** Sent without a complete answer: it may have been processed and charged. */
    case Timeout = 'timeout';

    public function isDefinitive(): bool
    {
        return match ($this) {
            self::Success, self::NotFound, self::Blocked, self::FaceNotAccepted => true,
            default => false,
        };
    }

    // Only answers Prembly documents as not processed, so a retry is never a second charge.
    public function isRetryable(): bool
    {
        return match ($this) {
            self::SourceUnavailable, self::RateLimited, self::ServiceUnavailable, self::Unreachable => true,
            default => false,
        };
    }

    public function needsAttention(): bool
    {
        return match ($this) {
            self::NoWallet, self::InsufficientFunds, self::Unauthorized, self::Forbidden => true,
            default => false,
        };
    }

    public function wasAnswered(): bool
    {
        return $this !== self::Unreachable && $this !== self::Timeout;
    }
}
