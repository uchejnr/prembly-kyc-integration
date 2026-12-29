<?php

declare(strict_types=1);

namespace PremblyKyc;

use Illuminate\Http\Client\Factory;
use PremblyKyc\Exception\InvalidInput;
use PremblyKyc\Http\DataReader;
use PremblyKyc\Http\Transport;
use PremblyKyc\Input\FaceImage;
use PremblyKyc\Input\IdentityNumber;
use PremblyKyc\Input\IdentityType;
use PremblyKyc\Input\RequestContext;
use PremblyKyc\Observer\NullRequestObserver;
use PremblyKyc\Observer\RequestObserver;
use PremblyKyc\Result\Attempt;
use PremblyKyc\Result\ConfidenceScale;
use PremblyKyc\Result\FaceMatchResult;
use PremblyKyc\Result\IdentityResult;
use PremblyKyc\Result\LivenessResult;
use PremblyKyc\Result\Operation;
use PremblyKyc\Result\ProviderStatus;
use SensitiveParameter;

/**
 * Provider problems never throw: they come back as the result's status. Only
 * invalid input throws, before anything is sent.
 */
final readonly class PremblyClient
{
    private Transport $transport;

    public function __construct(
        private Credentials $credentials,
        private ClientOptions $options,
        Factory $http,
        RequestObserver $observer = new NullRequestObserver,
    ) {
        $this->transport = new Transport($credentials, $options, $http, $observer);
    }

    public function isLive(): bool
    {
        return $this->credentials->isLive();
    }

    public function usesOfficialHost(): bool
    {
        return $this->options->usesOfficialHost();
    }

    public function faceImage(#[SensitiveParameter] string $bytes): FaceImage
    {
        return FaceImage::fromBytes($bytes, $this->options->maxImageBytes);
    }

    public function verifyBvn(IdentityNumber $bvn, ?RequestContext $context = null): IdentityResult
    {
        self::expect($bvn, IdentityType::Bvn);
        $operation = $this->options->bvnChannel === Operation::Bvn->value ? Operation::Bvn : Operation::BvnBasic;

        return $this->identity($operation, $bvn, $context);
    }

    public function verifyNin(IdentityNumber $nin, ?RequestContext $context = null): IdentityResult
    {
        self::expect($nin, IdentityType::Nin);
        $operation = $this->options->ninChannel === Operation::NinBasic->value ? Operation::NinBasic : Operation::NinLevel2;

        return $this->identity($operation, $nin, $context);
    }

    public function checkLiveness(FaceImage $image, ?RequestContext $context = null): LivenessResult
    {
        [$status, $attempts, $payload] = $this->transport->call(
            Operation::Liveness,
            ['image' => $image->dataUri()],
            $context,
            static function (array $data): ?array {
                $percent = DataReader::decimal($data['confidence_in_percentage'] ?? null);
                $fraction = DataReader::decimal($data['confidence'] ?? null);
                $points = match (true) {
                    $percent !== null => ConfidenceScale::Percent->toBasisPoints($percent),
                    $fraction !== null => ConfidenceScale::Fraction->toBasisPoints($fraction),
                    default => null,
                };

                return $points === null ? null : ['points' => $points, 'reported' => $percent ?? $fraction];
            },
        );

        return new LivenessResult($status, $attempts, $payload['points'] ?? null, $payload['reported'] ?? null);
    }

    public function matchFaceToBvn(FaceImage $image, IdentityNumber $bvn, ?RequestContext $context = null): FaceMatchResult
    {
        self::expect($bvn, IdentityType::Bvn);

        return $this->faceWithRecord(Operation::BvnWithFace, $image, $bvn, $context);
    }

    public function matchFaceToNin(FaceImage $image, IdentityNumber $nin, ?RequestContext $context = null): FaceMatchResult
    {
        self::expect($nin, IdentityType::Nin);

        return $this->faceWithRecord(Operation::NinWithFace, $image, $nin, $context);
    }

    public function compareFaces(FaceImage $reference, FaceImage $face, ?RequestContext $context = null): FaceMatchResult
    {
        [$status, $attempts, $payload] = $this->transport->call(
            Operation::ImageComparison,
            ['image_one' => $reference->dataUri(), 'image_two' => $face->dataUri()],
            $context,
            static function (array $data): ?array {
                $confidence = DataReader::decimal($data['confidence'] ?? null);

                return $confidence === null ? null : ['confidence' => $confidence];
            },
        );

        return new FaceMatchResult($status, $attempts, null, $payload['confidence'] ?? null);
    }

    private function identity(Operation $operation, IdentityNumber $number, ?RequestContext $context): IdentityResult
    {
        [$status, $attempts, $payload] = $this->transport->call(
            $operation,
            ['number' => $number->digits()],
            $context,
            static function (array $data): ?array {
                // Checked first: a flag must count even when the names are unusable.
                if (DataReader::flagged($data['watchListed'] ?? null)) {
                    return ['flagged' => true];
                }
                $first = DataReader::name($data, ['firstName', 'firstname', 'first_name']);
                $last = DataReader::name($data, ['lastName', 'surname', 'lastname', 'last_name']);
                if ($first === null || $last === null) {
                    return null;
                }

                return [
                    'first' => $first,
                    'last' => $last,
                    'middle' => DataReader::name($data, ['middleName', 'middlename', 'middle_name']),
                    'birth' => DataReader::date($data, ['dateOfBirth', 'birthdate', 'date_of_birth']),
                ];
            },
        );

        // A watchlisted record on an otherwise successful answer means the same as `07`.
        if (isset($payload['flagged'])) {
            return new IdentityResult(ProviderStatus::Blocked, $attempts);
        }

        return new IdentityResult($status, $attempts, $payload['first'] ?? null, $payload['last'] ?? null, $payload['middle'] ?? null, $payload['birth'] ?? null);
    }

    private function faceWithRecord(Operation $operation, FaceImage $image, IdentityNumber $number, ?RequestContext $context): FaceMatchResult
    {
        [$status, $attempts, $payload] = $this->transport->call(
            $operation,
            ['number' => $number->digits(), 'image' => $image->dataUri()],
            $context,
            static function (array $data): ?array {
                $face = DataReader::object($data['face_data'] ?? null);
                $matched = $face['status'] ?? null;
                $confidence = DataReader::decimal($face['confidence'] ?? null);
                $code = $face['response_code'] ?? null;
                if (! is_bool($matched) && $confidence === null) {
                    return null;
                }

                return [
                    'matched' => is_bool($matched) ? $matched : null,
                    'confidence' => $confidence,
                    'code' => is_string($code) && preg_match('/\A[0-9]{2}\z/', $code) === 1 ? $code : null,
                ];
            },
        );

        return new FaceMatchResult($status, $attempts, $payload['matched'] ?? null, $payload['confidence'] ?? null, $payload['code'] ?? null);
    }

    private static function expect(IdentityNumber $number, IdentityType $type): void
    {
        if ($number->type !== $type) {
            throw new InvalidInput("Expected a {$type->label()}, got a {$number->type->label()}.");
        }
    }

    /** @return list<Attempt> */
    public static function attemptsOf(IdentityResult|LivenessResult|FaceMatchResult ...$results): array
    {
        $attempts = [];
        foreach ($results as $result) {
            array_push($attempts, ...$result->attempts);
        }

        return $attempts;
    }
}
