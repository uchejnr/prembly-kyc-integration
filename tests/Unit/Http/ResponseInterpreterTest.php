<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Http\ResponseInterpreter;
use PremblyKyc\Result\Operation;
use PremblyKyc\Result\ProviderStatus;

/** The mapping from https://docs.prembly.com/api-reference/errors. */
final class ResponseInterpreterTest extends TestCase
{
    /** @return iterable<string, array{int, array<string, mixed>|null, ProviderStatus}> */
    public static function identityAnswers(): iterable
    {
        $ok = ['status' => true, 'response_code' => '00'];

        yield '00 success' => [200, $ok, ProviderStatus::Success];
        yield '01 not found' => [200, ['status' => false, 'response_code' => '01'], ProviderStatus::NotFound];
        yield '02 source unavailable' => [200, ['status' => false, 'response_code' => '02'], ProviderStatus::SourceUnavailable];
        yield '03 no wallet' => [200, ['status' => false, 'response_code' => '03'], ProviderStatus::NoWallet];
        yield '04 low balance (HTTP 400)' => [400, ['status' => false, 'response_code' => '04'], ProviderStatus::InsufficientFunds];
        yield '05 invalid request (HTTP 400)' => [400, ['status' => false, 'response_code' => '05'], ProviderStatus::InvalidRequest];
        yield '06 partial match' => [200, ['status' => false, 'response_code' => '06'], ProviderStatus::PartialMatch];
        yield '07 blocked or watchlisted' => [200, ['status' => false, 'response_code' => '07'], ProviderStatus::Blocked];
        yield '08 already verified' => [200, ['status' => false, 'response_code' => '08'], ProviderStatus::AlreadyVerified];
        yield '99 unexpected (HTTP 500)' => [500, ['status' => false, 'response_code' => '99'], ProviderStatus::ProviderError];
        yield 'an undocumented code' => [200, ['status' => false, 'response_code' => '42'], ProviderStatus::ProviderError];
        yield '401 beats the body' => [401, $ok, ProviderStatus::Unauthorized];
        yield '403' => [403, ['status' => false, 'message' => 'Your account is not verified'], ProviderStatus::Forbidden];
        yield '429' => [429, ['status' => false, 'errors' => ['code' => 'throttled', 'wait_seconds' => 5]], ProviderStatus::RateLimited];
        yield '402' => [402, null, ProviderStatus::InsufficientFunds];
        yield '422 on an identity channel' => [422, null, ProviderStatus::InvalidRequest];
        yield '400 without a code' => [400, ['status' => false, 'errors' => ['number' => ['Invalid']]], ProviderStatus::InvalidRequest];
        yield '503' => [503, null, ProviderStatus::ServiceUnavailable];
        yield '500 without a code' => [500, null, ProviderStatus::ProviderError];
        yield '502' => [502, null, ProviderStatus::ProviderError];
        yield '504' => [504, null, ProviderStatus::ProviderError];
        yield '402 with code 03 (biometric low balance)' => [402, ['status' => false, 'response_code' => '03'], ProviderStatus::InsufficientFunds];
        yield 'a redirect' => [302, null, ProviderStatus::ProviderError];
        yield '404' => [404, null, ProviderStatus::ProviderError];
        yield '00 with status false' => [200, ['status' => false, 'response_code' => '00'], ProviderStatus::Malformed];
        yield '00 with status as text' => [200, ['status' => 'true', 'response_code' => '00'], ProviderStatus::Malformed];
        yield '00 on a non-200' => [201, $ok, ProviderStatus::Malformed];
        yield '200 without a code' => [200, ['status' => true], ProviderStatus::Malformed];
        yield '200 without a body' => [200, null, ProviderStatus::Malformed];
        yield 'a numeric code' => [200, ['status' => true, 'response_code' => 0], ProviderStatus::Malformed];
    }

    /** @param  array<string, mixed>|null  $body */
    #[DataProvider('identityAnswers')]
    public function test_identity_answers_are_mapped(int $http, ?array $body, ProviderStatus $expected): void
    {
        $this->assertSame($expected, ResponseInterpreter::status(Operation::BvnBasic, $http, $body));
    }

    public function test_422_on_a_biometric_channel_means_the_face_was_not_accepted(): void
    {
        foreach ([Operation::Liveness, Operation::BvnWithFace, Operation::NinWithFace, Operation::ImageComparison] as $operation) {
            $this->assertSame(ProviderStatus::FaceNotAccepted, ResponseInterpreter::status($operation, 422, ['status' => false, 'response_code' => '05']));
        }
    }

    public function test_only_two_digit_codes_are_read(): void
    {
        $this->assertSame('07', ResponseInterpreter::responseCode(['response_code' => '07']));
        $this->assertNull(ResponseInterpreter::responseCode(['response_code' => '7']));
        $this->assertNull(ResponseInterpreter::responseCode(['response_code' => '007']));
        $this->assertNull(ResponseInterpreter::responseCode(['response_code' => 7]));
        $this->assertNull(ResponseInterpreter::responseCode(null));
    }

    public function test_the_verification_reference_is_read_only_when_safe(): void
    {
        $this->assertSame('6d4a3c1e-3b7f-4c1a', ResponseInterpreter::reference(['verification' => ['reference' => '6d4a3c1e-3b7f-4c1a']]));
        $this->assertNull(ResponseInterpreter::reference(['verification' => ['reference' => '<script>']]));
        $this->assertNull(ResponseInterpreter::reference(['verification' => ['reference' => str_repeat('a', 101)]]));
        $this->assertNull(ResponseInterpreter::reference(['verification' => 'ref']));
        $this->assertNull(ResponseInterpreter::reference(null));
    }

    public function test_the_wait_is_read_from_a_throttled_answer(): void
    {
        $this->assertSame(5, ResponseInterpreter::waitSeconds(['errors' => ['code' => 'throttled', 'wait_seconds' => 5]]));
        $this->assertNull(ResponseInterpreter::waitSeconds(['errors' => ['wait_seconds' => '5']]));
        $this->assertNull(ResponseInterpreter::waitSeconds(['errors' => ['wait_seconds' => -1]]));
        $this->assertNull(ResponseInterpreter::waitSeconds(null));
    }

    public function test_billing_without_a_body_is_unknown(): void
    {
        $this->assertNull(ResponseInterpreter::billing(null)->wasCharged);
    }
}
