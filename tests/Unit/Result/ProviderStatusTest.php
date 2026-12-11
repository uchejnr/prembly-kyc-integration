<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Result;

use PHPUnit\Framework\TestCase;
use PremblyKyc\Result\ProviderStatus;

final class ProviderStatusTest extends TestCase
{
    /**
     * Retrying must never risk a second charge: only answers Prembly documents
     * as not processed, and a connection that was never made.
     */
    public function test_only_unprocessed_answers_are_retryable(): void
    {
        $this->assertSame(
            [ProviderStatus::SourceUnavailable, ProviderStatus::RateLimited, ProviderStatus::ServiceUnavailable, ProviderStatus::Unreachable],
            array_values(array_filter(ProviderStatus::cases(), static fn (ProviderStatus $s): bool => $s->isRetryable())),
        );
        $this->assertFalse(ProviderStatus::Timeout->isRetryable(), 'A timeout may have been processed and charged.');
        $this->assertFalse(ProviderStatus::ProviderError->isRetryable(), 'A 99 or 500 may have been processed.');
    }

    public function test_definitive_answers(): void
    {
        $this->assertSame(
            [ProviderStatus::Success, ProviderStatus::NotFound, ProviderStatus::Blocked, ProviderStatus::FaceNotAccepted],
            array_values(array_filter(ProviderStatus::cases(), static fn (ProviderStatus $s): bool => $s->isDefinitive())),
        );
    }

    public function test_statuses_that_need_attention(): void
    {
        $this->assertSame(
            [ProviderStatus::NoWallet, ProviderStatus::InsufficientFunds, ProviderStatus::Unauthorized, ProviderStatus::Forbidden],
            array_values(array_filter(ProviderStatus::cases(), static fn (ProviderStatus $s): bool => $s->needsAttention())),
        );
    }

    public function test_no_status_is_both_definitive_and_retryable(): void
    {
        foreach (ProviderStatus::cases() as $status) {
            $this->assertFalse($status->isDefinitive() && $status->isRetryable(), $status->value);
        }
    }

    public function test_only_transport_failures_were_not_answered(): void
    {
        $this->assertSame(
            [ProviderStatus::Unreachable, ProviderStatus::Timeout],
            array_values(array_filter(ProviderStatus::cases(), static fn (ProviderStatus $s): bool => ! $s->wasAnswered())),
        );
    }
}
