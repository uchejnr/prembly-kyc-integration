<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

/** @see https://docs.prembly.com/api-reference/identity-verification/ng */
enum Operation: string
{
    case Bvn = 'bvn';
    case BvnBasic = 'bvn_basic';
    case NinLevel2 = 'nin_level_2';
    case NinBasic = 'nin_basic';
    case Liveness = 'liveliness_check';
    case BvnWithFace = 'bvn_w_face';
    case NinWithFace = 'nin_w_face';
    case ImageComparison = 'image_comparison';

    public function path(): string
    {
        return "/api/v1/verification/api/{$this->value}/";
    }

    public function isBiometric(): bool
    {
        return match ($this) {
            self::Liveness, self::BvnWithFace, self::NinWithFace, self::ImageComparison => true,
            default => false,
        };
    }
}
