<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PremblyKyc\Exception\InvalidInput;
use PremblyKyc\Input\IdentityNumber;
use PremblyKyc\Result\ProviderStatus;
use PremblyKyc\Tests\Fixtures\PremblyResponses;

/** Nothing invalid is ever sent, and nothing secret goes anywhere else. */
final class SecurityTest extends FeatureTestCase
{
    public function test_a_malformed_number_never_reaches_prembly(): void
    {
        Http::fake();

        foreach (['2221234567', '22212345678 ', '２２２１２３４５６７８'] as $value) {
            try {
                $this->client()->verifyBvn(IdentityNumber::bvn($value));
                $this->fail('A malformed BVN was accepted.');
            } catch (InvalidInput) {
            }
        }

        Http::assertNothingSent();
        $this->assertSame([], $this->observer->events, 'Nothing is announced either.');
    }

    public function test_a_number_of_the_wrong_type_is_refused_before_sending(): void
    {
        Http::fake();
        $client = $this->client();

        foreach ([
            fn () => $client->verifyBvn($this->nin()),
            fn () => $client->verifyNin($this->bvn()),
            fn () => $client->matchFaceToBvn($client->faceImage(self::JPEG), $this->nin()),
            fn () => $client->matchFaceToNin($client->faceImage(self::JPEG), $this->bvn()),
        ] as $call) {
            try {
                $call();
                $this->fail('A number of the wrong type was accepted.');
            } catch (InvalidInput $exception) {
                $this->assertStringStartsWith('Expected a ', $exception->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_an_image_that_is_not_a_face_photo_is_refused_before_sending(): void
    {
        Http::fake();

        $this->expectException(InvalidInput::class);
        try {
            $this->client()->faceImage('GIF89a');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_redirects_are_never_followed(): void
    {
        Http::fake([
            'api.prembly.com/*' => Http::response('', 302, ['Location' => 'https://elsewhere.example/steal']),
            'elsewhere.example/*' => Http::response(PremblyResponses::bvnBasic()),
        ]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::ProviderError, $result->status);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'elsewhere.example'));
    }

    public function test_the_key_goes_only_to_the_configured_host(): void
    {
        Http::fake(['*' => Http::response(PremblyResponses::bvnBasic())]);

        $this->client()->verifyBvn($this->bvn());

        Http::assertSent(fn (Request $request): bool => parse_url($request->url(), PHP_URL_HOST) === 'api.prembly.com'
            && parse_url($request->url(), PHP_URL_SCHEME) === 'https'
            && $request->hasHeader('X-API-Key', self::KEY)
            && ! str_contains($request->url(), self::KEY)
            && ! str_contains($request->url(), self::BVN));
    }

    public function test_transport_errors_are_dropped_unread(): void
    {
        Http::fake(['*' => Http::failedConnection('cURL error 7: connection refused for https://api.prembly.com with '.self::KEY)]);

        $result = $this->client()->verifyBvn($this->bvn());

        $this->assertSame(ProviderStatus::Unreachable, $result->status);
        $this->assertStringNotContainsString(self::KEY, print_r($result, true));
    }
}
