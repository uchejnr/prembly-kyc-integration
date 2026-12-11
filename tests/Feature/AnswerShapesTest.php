<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PremblyKyc\Result\ProviderStatus;
use PremblyKyc\Tests\Fixtures\PremblyResponses;

/** Answers Prembly documents only in passing, or that come from proxies in front of it. */
final class AnswerShapesTest extends FeatureTestCase
{
    // The guides mention PENDING without saying when it happens on direct calls.
    public function test_verification_status_is_not_interpreted(): void
    {
        $body = PremblyResponses::bvnBasic();
        $body['verification'] = ['status' => 'PENDING', 'reference' => 'ref-pending-0001'];
        Http::fake(['*' => Http::response($body)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Success, $result->status);
        $this->assertSame('ref-pending-0001', $result->lastAttempt()->providerReference);
        Http::assertSentCount(1);
    }

    public function test_the_sandbox_billing_shape_is_read_as_not_charged(): void
    {
        $body = PremblyResponses::liveness();
        $body['is_sandbox'] = true;
        $body['billing_info'] = ['was_charged' => false, 'amount' => 0, 'message' => 'No charges in sandbox mode'];
        Http::fake(['*' => Http::response($body)]);
        $client = $this->client();

        $result = $client->checkLiveness($client->faceImage(self::JPEG));

        $this->assertTrue($result->succeeded());
        $billing = $result->lastAttempt()->billing;
        $this->assertFalse($billing->wasCharged);
        $this->assertSame(0, $billing->amountMinor);
        $this->assertNull($billing->currency);
    }

    public function test_an_amount_sent_as_a_json_decimal_is_left_unknown(): void
    {
        $body = PremblyResponses::bvnBasic();
        $body['billing_info'] = ['was_charged' => true, 'amount' => 100.5, 'currency' => 'NGN'];
        Http::fake(['*' => Http::response($body)]);

        $billing = $this->client()->verifyBvn($this->bvn())->lastAttempt()->billing;

        $this->assertTrue($billing->wasCharged);
        $this->assertNull($billing->amountMinor);
        $this->assertSame('NGN', $billing->currency);
    }

    // The errors page: biometric channels report a low balance as 03 with HTTP 402, "not 04".
    public function test_a_low_balance_on_a_face_channel_needs_attention_and_is_not_retried(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::code('03', null, 'Insufficient balance'), 402)]);
        $client = $this->client();

        $result = $client->matchFaceToBvn($client->faceImage(self::JPEG), $this->bvn());

        $this->assertSame(ProviderStatus::InsufficientFunds, $result->status);
        $this->assertTrue($result->status->needsAttention());
        $this->assertSame('03', $result->lastAttempt()->responseCode);
        $this->assertNull($result->lastAttempt()->billing->wasCharged);
        Http::assertSentCount(1);
    }

    /** @return array<string, array{int}> */
    public static function gatewayErrors(): array
    {
        return ['502 bad gateway' => [502], '504 gateway timeout' => [504]];
    }

    #[DataProvider('gatewayErrors')]
    public function test_a_gateway_error_page_is_an_unknown_outcome(int $http): void
    {
        Http::fake(['*' => Http::response('<html><body><h1>Bad Gateway</h1></body></html>', $http, ['Content-Type' => 'text/html'])]);
        $client = $this->client();

        $result = $client->checkLiveness($client->faceImage(self::JPEG));

        $this->assertSame(ProviderStatus::ProviderError, $result->status);
        $this->assertFalse($result->status->isRetryable());
        $attempt = $result->lastAttempt();
        $this->assertSame($http, $attempt->httpStatus);
        $this->assertNull($attempt->responseCode);
        $this->assertNull($attempt->billing->wasCharged);
        $this->assertNull($result->confidenceBasisPoints);
        Http::assertSentCount(1);
    }

    public function test_an_empty_200_is_malformed_with_an_unknown_charge(): void
    {
        Http::fake(['*' => Http::response('', 200)]);

        $result = $this->client()->verifyNin($this->nin());

        $this->assertSame(ProviderStatus::Malformed, $result->status);
        $this->assertNull($result->lastAttempt()->billing->wasCharged);
        $this->assertNull($result->firstName);
        Http::assertSentCount(1);
    }

    public function test_a_success_without_usable_data_is_malformed_but_billing_is_kept(): void
    {
        $body = PremblyResponses::bvnBasic();
        $body['data'] = 'Verification Successful';
        Http::fake(['*' => Http::response($body)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Malformed, $result->status);
        $this->assertTrue($result->lastAttempt()->billing->wasCharged);
        $this->assertSame(10000, $result->lastAttempt()->billing->amountMinor);
    }
}
