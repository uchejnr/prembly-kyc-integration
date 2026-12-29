<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PremblyKyc\ClientOptions;
use PremblyKyc\Input\RequestContext;
use PremblyKyc\Result\ConfidenceScale;
use PremblyKyc\Result\Operation;
use PremblyKyc\Result\ProviderStatus;
use PremblyKyc\Tests\Fixtures\PremblyResponses;

/** What each channel sends, and what it reads from the documented answers. */
final class ClientRequestsTest extends FeatureTestCase
{
    public function test_bvn_basic_request_and_answer(): void
    {
        Http::fake(['api.prembly.com/*' => Http::response(PremblyResponses::bvnBasic())]);

        $result = $this->client()->verifyBvn($this->bvn(), new RequestContext('01JCHECKBVN'));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.prembly.com/api/v1/verification/api/bvn_basic/'
            && $request->hasHeader('X-API-Key', self::KEY)
            && $request->hasHeader('Accept', 'application/json')
            && $request->isJson()
            && $request->data() === ['number' => self::BVN, 'metadata' => ['check_id' => '01JCHECKBVN', 'app' => 'example-app']]);
        $this->assertSame(ProviderStatus::Success, $result->status);
        $this->assertTrue($result->succeeded());
        $this->assertSame('ADAEZE', $result->firstName);
        $this->assertSame('NGOZI', $result->middleName);
        $this->assertSame('OKAFOR', $result->lastName);
        $this->assertSame('1990-01-31', $result->dateOfBirth);
        $attempt = $result->lastAttempt();
        $this->assertSame(Operation::BvnBasic, $attempt->operation);
        $this->assertSame(200, $attempt->httpStatus);
        $this->assertSame('00', $attempt->responseCode);
        $this->assertTrue($attempt->billing->wasCharged);
        $this->assertSame(10000, $attempt->billing->amountMinor);
        $this->assertSame('NGN', $attempt->billing->currency);
        $this->assertNull($attempt->providerReference, 'The BVN Basic sample carries no verification object.');
        $this->assertSame('01JCHECKBVN', $attempt->checkId);
    }

    public function test_the_standard_bvn_channel_is_used_when_configured(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::bvn())]);

        $result = $this->client(new ClientOptions(bvnChannel: 'bvn'))->verifyBvn($this->bvn());

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.prembly.com/api/v1/verification/api/bvn/'
            && $request->data() === ['number' => self::BVN]);
        $this->assertTrue($result->succeeded());
        $this->assertSame(Operation::Bvn, $result->lastAttempt()->operation);
        $this->assertSame(['ADAEZE', 'NGOZI', 'OKAFOR', '1990-01-31'], [$result->firstName, $result->middleName, $result->lastName, $result->dateOfBirth]);
        $kept = print_r($result, true);
        foreach ([PremblyResponses::BASE64_PHOTO, '33333333333', '8031234567', 'Example Street'] as $private) {
            $this->assertStringNotContainsString($private, $kept);
        }
    }

    public function test_a_watchlisted_bvn_record_is_blocked_and_keeps_its_billing(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::bvn('True'))]);

        $result = $this->client(new ClientOptions(bvnChannel: 'bvn'))->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Blocked, $result->status);
        $this->assertNull($result->firstName);
        $this->assertCount(1, $result->attempts);
        $this->assertSame([ProviderStatus::Success, '00', true], [$result->lastAttempt()->status, $result->lastAttempt()->responseCode, $result->lastAttempt()->billing->wasCharged]);
    }

    public function test_nin_uses_level_2_by_default_with_its_lower_case_fields(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::ninLevel2())]);

        $result = $this->client()->verifyNin($this->nin());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/verification/api/nin_level_2/')
            && $request->data() === ['number' => self::NIN, 'metadata' => ['app' => 'example-app']]);
        $this->assertTrue($result->succeeded());
        $this->assertSame(['ADAEZE', 'NGOZI', 'OKAFOR', '1990-01-31'], [$result->firstName, $result->middleName, $result->lastName, $result->dateOfBirth]);
    }

    public function test_nin_basic_is_used_when_configured(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::ninLevel2())]);

        $this->client(new ClientOptions(ninChannel: 'nin_basic'))->verifyNin($this->nin());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/verification/api/nin_basic/'));
    }

    public function test_no_metadata_is_sent_without_a_context_or_tag(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::bvnBasic())]);

        $this->client(new ClientOptions)->verifyBvn($this->bvn());

        Http::assertSent(fn (Request $request): bool => $request->data() === ['number' => self::BVN]);
    }

    public function test_liveness_sends_a_data_uri_and_reads_the_percentage(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::liveness(0.9123, 91.23))]);
        $client = $this->client();

        $result = $client->checkLiveness($client->faceImage(self::JPEG));

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/verification/api/liveliness_check/')
            && $request['image'] === 'data:image/jpeg;base64,'.base64_encode(self::JPEG));
        $this->assertTrue($result->succeeded());
        $this->assertSame(9123, $result->confidenceBasisPoints);
        $this->assertSame('91.23', $result->reportedConfidence);
    }

    public function test_liveness_falls_back_to_the_fraction_when_no_percentage_is_given(): void
    {
        $body = PremblyResponses::liveness();
        $body['data'] = ['confidence' => 0.75];
        Http::fake(['*' => Http::response($body)]);
        $client = $this->client();

        $result = $client->checkLiveness($client->faceImage(self::JPEG));

        $this->assertSame(7500, $result->confidenceBasisPoints);
        $this->assertSame('0.75', $result->reportedConfidence);
    }

    public function test_liveness_without_a_usable_confidence_is_malformed(): void
    {
        $body = PremblyResponses::liveness();
        $body['data'] = ['confidence_in_percentage' => 'high'];
        Http::fake(['*' => Http::response($body)]);
        $client = $this->client();

        $result = $client->checkLiveness($client->faceImage(self::JPEG));

        $this->assertSame(ProviderStatus::Malformed, $result->status);
        $this->assertNull($result->confidenceBasisPoints);
        $this->assertTrue($result->lastAttempt()->billing->wasCharged, 'A malformed answer keeps its billing.');
    }

    public function test_bvn_with_face_keeps_the_confidence_as_reported(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::bvnWithFace(true, 0.040414428711))]);
        $client = $this->client();

        $result = $client->matchFaceToBvn($client->faceImage(self::JPEG), $this->bvn());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/verification/api/bvn_w_face/')
            && $request['number'] === self::BVN
            && $request['image'] === 'data:image/jpeg;base64,'.base64_encode(self::JPEG));
        $this->assertTrue($result->succeeded());
        $this->assertTrue($result->matched);
        $this->assertSame('0.040414428711', $result->reportedConfidence, 'Every reported decimal is kept.');
        $this->assertSame('00', $result->faceResponseCode);
        $this->assertSame(404, $result->confidenceBasisPoints(ConfidenceScale::Fraction));
        $this->assertSame(4, $result->confidenceBasisPoints(ConfidenceScale::Percent));
        $this->assertSame('6d4a3c1e-3b7f-4c1a-9a65-2f0c6b0e9d11', $result->lastAttempt()->providerReference);
    }

    public function test_a_face_mismatch_is_a_successful_check_with_a_negative_verdict(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::bvnWithFace(false, 12.5))]);
        $client = $this->client();

        $result = $client->matchFaceToBvn($client->faceImage(self::JPEG), $this->bvn());

        $this->assertSame(ProviderStatus::Success, $result->status, 'Prembly bills a mismatch as a completed check.');
        $this->assertFalse($result->matched);
        $this->assertSame('01', $result->faceResponseCode);
    }

    public function test_bvn_with_face_without_face_data_is_malformed(): void
    {
        $body = PremblyResponses::bvnWithFace();
        $data = $body['data'];
        $this->assertIsArray($data);
        unset($data['face_data']);
        $body['data'] = $data;
        Http::fake(['*' => Http::response($body)]);
        $client = $this->client();

        $result = $client->matchFaceToBvn($client->faceImage(self::JPEG), $this->bvn());

        $this->assertSame(ProviderStatus::Malformed, $result->status);
        $this->assertNull($result->matched);
    }

    public function test_nin_with_face(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::ninWithFace())]);
        $client = $this->client();

        $result = $client->matchFaceToNin($client->faceImage(self::JPEG), $this->nin());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/verification/api/nin_w_face/')
            && $request['number'] === self::NIN && is_string($request['image']));
        $this->assertTrue($result->matched);
        $this->assertSame('99.98', $result->reportedConfidence);
        $this->assertSame(9998, $result->confidenceBasisPoints(ConfidenceScale::Percent));
        $this->assertNull($result->confidenceBasisPoints(ConfidenceScale::Fraction), 'A value above 1 is never read as a fraction.');
    }

    public function test_image_comparison_has_no_verdict_only_a_confidence(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::imageComparison())]);
        $client = $this->client();
        $png = "\x89PNG\r\n\x1A\nreference";

        $result = $client->compareFaces($client->faceImage($png), $client->faceImage(self::JPEG));

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/verification/api/image_comparison/')
            && $request['image_one'] === 'data:image/png;base64,'.base64_encode($png)
            && $request['image_two'] === 'data:image/jpeg;base64,'.base64_encode(self::JPEG));
        $this->assertTrue($result->succeeded());
        $this->assertNull($result->matched);
        $this->assertSame('100', $result->reportedConfidence);
    }

    public function test_a_success_without_names_is_malformed_but_keeps_its_billing(): void
    {
        $body = PremblyResponses::bvnBasic();
        $body['data'] = ['firstName' => 'ADAEZE'];
        Http::fake(['*' => Http::response($body)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Malformed, $result->status);
        $this->assertNull($result->firstName);
        $this->assertTrue($result->lastAttempt()->billing->wasCharged);
        $this->assertCount(1, $result->attempts, 'A malformed answer is not retried.');
    }

    public function test_an_unreadable_date_of_birth_leaves_only_the_date_empty(): void
    {
        $body = PremblyResponses::bvnBasic();
        $data = $body['data'];
        $this->assertIsArray($data);
        $data['dateOfBirth'] = '1990-31-01';
        $body['data'] = $data;
        Http::fake(['*' => Http::response($body)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertTrue($result->succeeded());
        $this->assertSame('ADAEZE', $result->firstName);
        $this->assertNull($result->dateOfBirth);
    }

    public function test_a_non_json_answer_is_malformed_with_unknown_billing(): void
    {
        Http::fake(['*' => Http::response('<html>gateway</html>', 200, ['Content-Type' => 'text/html'])]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Malformed, $result->status);
        $this->assertNull($result->lastAttempt()->billing->wasCharged);
        $this->assertNull($result->lastAttempt()->responseCode);
    }
}
