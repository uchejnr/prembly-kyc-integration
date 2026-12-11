<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PremblyKyc\ClientOptions;
use PremblyKyc\Result\ProviderStatus;
use PremblyKyc\Tests\Fixtures\PremblyResponses;

/**
 * Retries can never cause a second charge: only answers Prembly documents
 * as not processed are retried, and every attempt is reported.
 */
final class RetryTest extends FeatureTestCase
{
    public function test_source_unavailable_is_retried_once_after_a_second(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(PremblyResponses::code('02', false), 200)
            ->push(PremblyResponses::bvnBasic())]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertTrue($result->succeeded());
        $this->assertCount(2, $result->attempts);
        $this->assertSame([ProviderStatus::SourceUnavailable, ProviderStatus::Success], [$result->attempts[0]->status, $result->attempts[1]->status]);
        $this->assertSame([1, 2], [$result->attempts[0]->number, $result->attempts[1]->number]);
        $this->assertFalse($result->attempts[0]->billing->wasCharged);
        $this->assertTrue($result->attempts[1]->billing->wasCharged);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
        Sleep::assertSequence([Sleep::for(1)->second()]);
    }

    public function test_attempts_stop_at_the_limit_and_the_last_status_is_reported(): void
    {
        Http::fake(['*' => Http::response(null, 503)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::ServiceUnavailable, $result->status);
        $this->assertCount(2, $result->attempts);
        Http::assertSentCount(2);
    }

    public function test_a_single_attempt_disables_retries(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::code('02', false))]);

        $result = $this->client(new ClientOptions(maxAttempts: 1))->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::SourceUnavailable, $result->status);
        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_a_throttle_is_retried_after_its_wait_when_it_fits(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(PremblyResponses::throttled(2), 429)
            ->push(PremblyResponses::bvnBasic())]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertTrue($result->succeeded());
        $this->assertSame(ProviderStatus::RateLimited, $result->attempts[0]->status);
        $this->assertNull($result->attempts[0]->billing->wasCharged);
        Sleep::assertSequence([Sleep::for(2)->seconds()]);
    }

    public function test_a_throttle_longer_than_allowed_is_not_waited_for(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::throttled(30), 429)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::RateLimited, $result->status);
        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_a_zero_wait_limit_retries_at_once(): void
    {
        Http::fake(['*' => Http::sequence()->push(PremblyResponses::code('02', false))->push(PremblyResponses::bvnBasic())]);

        $result = $this->client(new ClientOptions(maxRetryWaitSeconds: 0))->verifyBvn($this->bvn());

        $this->assertTrue($result->succeeded());
        Sleep::assertNeverSlept();
    }

    public function test_a_connection_that_was_never_made_is_retried(): void
    {
        Http::fake(['*' => Http::sequence()
            ->pushFailedConnection()
            ->push(PremblyResponses::bvnBasic())]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertTrue($result->succeeded());
        $this->assertSame(ProviderStatus::Unreachable, $result->attempts[0]->status);
        $this->assertNull($result->attempts[0]->httpStatus);
        $this->assertNull($result->attempts[0]->billing->wasCharged);
    }

    public function test_a_connect_timeout_is_retried_because_nothing_was_sent(): void
    {
        Http::fake(['*' => Http::sequence()
            ->pushResponse(static fn (Request $request): PromiseInterface => Create::rejectionFor(new ConnectTimeoutException('connect timed out', $request->toPsrRequest())))
            ->push(PremblyResponses::bvnBasic())]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Unreachable, $result->attempts[0]->status);
        $this->assertTrue($result->succeeded());
    }

    public function test_a_timeout_after_sending_is_never_retried_and_its_billing_is_unknown(): void
    {
        Http::fake(['*' => static fn (Request $request): PromiseInterface => Create::rejectionFor(new NetworkTimeoutException('timed out', $request->toPsrRequest()))]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Timeout, $result->status);
        $this->assertCount(1, $result->attempts);
        $this->assertNull($result->lastAttempt()->billing->wasCharged);
        Http::assertSentCount(1);
    }

    public function test_a_response_cut_off_mid_transfer_is_a_timeout(): void
    {
        Http::fake(['*' => static fn (Request $request): PromiseInterface => Create::rejectionFor(
            new ResponseTimeoutException('timed out reading', $request->toPsrRequest(), new PsrResponse(200)),
        )]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Timeout, $result->status);
        $this->assertCount(1, $result->attempts);
    }

    public function test_an_unexpected_error_is_never_retried(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::code('99', null), 500)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::ProviderError, $result->status);
        Http::assertSentCount(1);
    }

    public function test_a_definitive_answer_is_never_retried(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::code('01', true))]);

        $this->client()->verifyBvn($this->bvn());

        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }
}
