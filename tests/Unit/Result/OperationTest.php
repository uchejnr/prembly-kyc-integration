<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Result;

use PHPUnit\Framework\TestCase;
use PremblyKyc\Result\Operation;

final class OperationTest extends TestCase
{
    public function test_every_channel_has_its_documented_path(): void
    {
        $paths = [];
        foreach (Operation::cases() as $operation) {
            $paths[$operation->value] = $operation->path();
        }

        $this->assertSame([
            'bvn' => '/api/v1/verification/api/bvn/',
            'bvn_basic' => '/api/v1/verification/api/bvn_basic/',
            'nin_level_2' => '/api/v1/verification/api/nin_level_2/',
            'nin_basic' => '/api/v1/verification/api/nin_basic/',
            'liveliness_check' => '/api/v1/verification/api/liveliness_check/',
            'bvn_w_face' => '/api/v1/verification/api/bvn_w_face/',
            'nin_w_face' => '/api/v1/verification/api/nin_w_face/',
            'image_comparison' => '/api/v1/verification/api/image_comparison/',
        ], $paths);
    }

    public function test_only_face_channels_are_biometric(): void
    {
        $this->assertSame(
            [Operation::Liveness, Operation::BvnWithFace, Operation::NinWithFace, Operation::ImageComparison],
            array_values(array_filter(Operation::cases(), static fn (Operation $o): bool => $o->isBiometric())),
        );
    }
}
