<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PremblyKyc\Result\ProviderStatus;
use PremblyKyc\Tests\Fixtures\PremblyResponses;

/** Non-success answers: status, billing exactly as reported, and no retry. */
final class ClientOutcomesTest extends FeatureTestCase
{
    /** @return array<string, array{int, array<string, mixed>, ProviderStatus, ?bool}> */
    public static function answers(): array
    {
        return [
            '01 not found, charged' => [200, PremblyResponses::code('01', true), ProviderStatus::NotFound, true],
            '01 not found, not charged' => [200, PremblyResponses::code('01', false), ProviderStatus::NotFound, false],
            '07 blocked or watchlisted' => [200, PremblyResponses::code('07', true), ProviderStatus::Blocked, true],
            '03 no wallet' => [200, PremblyResponses::code('03', false), ProviderStatus::NoWallet, false],
            '04 low balance' => [400, PremblyResponses::code('04', false), ProviderStatus::InsufficientFunds, false],
            '05 invalid request' => [400, PremblyResponses::code('05', false), ProviderStatus::InvalidRequest, false],
            '08 already verified' => [200, PremblyResponses::code('08', null), ProviderStatus::AlreadyVerified, null],
            '99 unexpected' => [500, PremblyResponses::code('99', null), ProviderStatus::ProviderError, null],
            '401 wrong key' => [401, ['status' => false, 'message' => 'Invalid API key or inactive organisation'], ProviderStatus::Unauthorized, null],
            '403 not verified' => [403, ['status' => false, 'message' => 'Your account is not verified'], ProviderStatus::Forbidden, null],
            '402 low balance' => [402, ['status' => false, 'message' => 'Insufficient balance'], ProviderStatus::InsufficientFunds, null],
        ];
    }

    /** @param  array<string, mixed>  $body */
    #[DataProvider('answers')]
    public function test_answers_are_reported_with_their_billing_and_not_retried(int $http, array $body, ProviderStatus $status, ?bool $charged): void
    {
        Http::fake(['*' => Http::response($body, $http)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame($status, $result->status);
        $this->assertFalse($result->succeeded());
        $this->assertNull($result->firstName);
        $this->assertCount(1, $result->attempts);
        Http::assertSentCount(1);
        $this->assertSame($http, $result->lastAttempt()->httpStatus);
        $this->assertSame($charged, $result->lastAttempt()->billing->wasCharged);
    }

    public function test_a_face_without_a_usable_face_is_not_accepted(): void
    {
        Http::fake(['*' => Http::response(['status' => false, 'message' => 'No face detected'], 422)]);
        $client = $this->client();

        $result = $client->checkLiveness($client->faceImage(self::JPEG));

        $this->assertSame(ProviderStatus::FaceNotAccepted, $result->status);
        $this->assertTrue($result->status->isDefinitive());
        $this->assertNull($result->confidenceBasisPoints);
        Http::assertSentCount(1);
    }

    public function test_results_never_hold_record_photos_phone_numbers_or_bodies(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(PremblyResponses::ninLevel2())
            ->push(PremblyResponses::bvnWithFace())
            ->push(PremblyResponses::ninWithFace())]);
        $client = $this->client();

        $results = [
            $client->verifyNin($this->nin()),
            $client->matchFaceToBvn($client->faceImage(self::JPEG), $this->bvn()),
            $client->matchFaceToNin($client->faceImage(self::JPEG), $this->nin()),
        ];

        $dumped = print_r($results, true).var_export($results, true);
        $this->assertStringNotContainsString(PremblyResponses::BASE64_PHOTO, $dumped);
        $this->assertStringNotContainsString(PremblyResponses::PHONE, $dumped);
        $this->assertStringNotContainsString('person@example.com', $dumped);
        $this->assertStringNotContainsString(base64_encode(self::JPEG), $dumped, 'The submitted selfie is not kept either.');
    }
}
