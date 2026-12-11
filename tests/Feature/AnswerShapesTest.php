<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PremblyKyc\Result\ProviderStatus;
use PremblyKyc\Tests\Fixtures\PremblyResponses;

/**
 * Answer shapes that Prembly's documentation mentions only in passing, or
 * that come from infrastructure in front of it. These tests pin how the
 * package handles each one today; anything still open with Prembly (Q-26) is
 * read conservatively and never guessed.
 */
final class AnswerShapesTest extends FeatureTestCase
{
    /**
     * The guides list `verification.status` `PENDING` ("failed internally and
     * will be retried") but not when it occurs on direct calls or how the
     * result arrives. The package doesn't read `verification.status`: the
     * envelope (`00`, HTTP 200, `status: true`, usable data) decides, and the
     * reference is kept so the application can reconcile it.
     */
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

    /**
     * The shape the sandbox answered on 2026-11-27 (Q-26): `is_sandbox: true`,
     * `was_charged: false` and `amount` as the number 0, with no currency.
     */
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

    /** A decimal JSON number is not parsed through floating point: the amount stays unknown, the charge flag is kept. */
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

    /**
     * The Errors page says biometric endpoints report a low balance as `03`
     * with HTTP 402, "not 04", and to handle both. Either way staff must act,
     * and nothing is retried.
     */
    public function test_a_low_balance_on_a_face_channel_needs_staff_and_is_not_retried(): void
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

    /**
     * An HTML error page from a proxy or load balancer: the outcome is
     * unknown (Prembly may have processed the request), so it is not retried
     * and the charge stays unknown.
     */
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

    /** `00` with names but `data` that isn't an object can't be used, though billing is still recorded. */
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
