<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Fixtures;

/** Shaped on the samples in Prembly's API reference; the values are invented. */
final class PremblyResponses
{
    public const string BASE64_PHOTO = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHR8eHR0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/';

    public const string PHONE = '08031234567';

    /** @return array<string, mixed> */
    public static function billing(bool $charged = true, string $amount = '100.00'): array
    {
        return ['was_charged' => $charged, 'amount' => $amount, 'currency' => 'NGN'];
    }

    /** @return array<string, mixed> */
    public static function bvnBasic(): array
    {
        return [
            'status' => true,
            'response_code' => '00',
            'message' => 'Verification Successful',
            'data' => [
                'firstName' => 'ADAEZE',
                'middleName' => 'NGOZI',
                'lastName' => 'OKAFOR',
                'dateOfBirth' => '1990-01-31',
                'phoneNumber' => 8031234567,
            ],
            'billing_info' => self::billing(),
        ];
    }

    /** @return array<string, mixed> */
    public static function bvn(mixed $watchListed = 'False'): array
    {
        return [
            'status' => true,
            'response_code' => '00',
            'message' => 'Bank Verification Number (BVN) verification successful',
            'data' => [
                'bvn' => '22222222222',
                'nin' => '33333333333',
                'gender' => 'Female',
                'firstName' => 'ADAEZE',
                'middleName' => 'NGOZI',
                'lastName' => 'OKAFOR',
                'dateOfBirth' => '31-Jan-1990',
                'watchListed' => $watchListed,
                'base64Image' => self::BASE64_PHOTO,
                'phoneNumber1' => 8031234567,
                'residentialAddress' => '1 Example Street',
            ],
            'billing_info' => self::billing(),
        ];
    }

    /** @return array<string, mixed> */
    public static function ninLevel2(): array
    {
        return [
            'status' => true,
            'response_code' => '00',
            'message' => 'Verification Successful',
            'data' => [
                'photo' => self::BASE64_PHOTO,
                'gender' => 'f',
                'surname' => 'OKAFOR',
                'birthdate' => '31-01-1990',
                'firstname' => 'ADAEZE',
                'middlename' => 'NGOZI',
                'telephoneno' => self::PHONE,
            ],
            'billing_info' => self::billing(),
        ];
    }

    /** @return array<string, mixed> */
    public static function liveness(float $fraction = 0.9999, float $percent = 99.99): array
    {
        return [
            'status' => true,
            'response_code' => '00',
            'message' => 'Liveliness check completed',
            'data' => ['confidence' => $fraction, 'confidence_in_percentage' => $percent],
            'billing_info' => self::billing(),
        ];
    }

    /**
     * The documented sample pairs this confidence with "Fatch Match" (sic).
     *
     * @return array<string, mixed>
     */
    public static function bvnWithFace(bool $matched = true, float $confidence = 0.040414428711): array
    {
        return [
            'status' => true,
            'response_code' => '00',
            'message' => 'Verification Successful',
            'data' => [
                'bvn' => '22212345678',
                'nin' => '12345678901',
                'email' => 'person@example.com',
                'title' => 'Mrs',
                'gender' => 'Female',
                'lastName' => 'OKAFOR',
                'phoneNumber1' => self::PHONE,
                'base64Image' => self::BASE64_PHOTO,
                'meta' => [],
                'face_data' => [
                    'status' => $matched,
                    'message' => $matched ? 'Fatch Match' : 'Face does not match',
                    'confidence' => $confidence,
                    'response_code' => $matched ? '00' : '01',
                    'face_image_provided' => 'data:image/jpeg;base64,'.self::BASE64_PHOTO,
                ],
            ],
            'verification' => ['status' => 'VERIFIED', 'reference' => '6d4a3c1e-3b7f-4c1a-9a65-2f0c6b0e9d11', 'verification_id' => '0b7f5a52-7c3c-4a7e-8f0c-6a1d2e3f4b5c'],
            'billing_info' => self::billing(),
        ];
    }

    /** @return array<string, mixed> */
    public static function ninWithFace(): array
    {
        return [
            'status' => true,
            'response_code' => '00',
            'message' => 'Verification Successful',
            'data' => [
                'detail' => 'NIN Verification Successful',
                'nin_data' => ['nin' => '12345678901', 'photo' => self::BASE64_PHOTO, 'surname' => 'OKAFOR', 'telephoneno' => self::PHONE],
                'face_data' => ['status' => true, 'message' => 'Face Match', 'image_one' => self::BASE64_PHOTO, 'image_two' => self::BASE64_PHOTO, 'confidence' => 99.98, 'response_code' => '00'],
            ],
            'billing_info' => self::billing(),
        ];
    }

    /** @return array<string, mixed> */
    public static function imageComparison(): array
    {
        return [
            'status' => true,
            'response_code' => '00',
            'message' => 'Fatch Match',
            'data' => ['message' => 'Fatch Match', 'confidence' => 100, 'detail' => 'Fatch Match'],
            'billing_info' => self::billing(),
        ];
    }

    /** @return array<string, mixed> */
    public static function code(string $code, ?bool $charged = false, string $message = 'Request failed'): array
    {
        $body = ['status' => false, 'response_code' => $code, 'message' => $message, 'detail' => $message];
        if ($charged !== null) {
            $body['billing_info'] = self::billing($charged, $charged ? '100.00' : '0.00');
        }

        return $body;
    }

    /** @return array<string, mixed> */
    public static function throttled(int $waitSeconds): array
    {
        return [
            'status' => false,
            'message' => "Request was throttled. Expected available in {$waitSeconds} seconds.",
            'errors' => ['code' => 'throttled', 'wait_seconds' => $waitSeconds],
        ];
    }
}
