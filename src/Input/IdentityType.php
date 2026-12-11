<?php

declare(strict_types=1);

namespace PremblyKyc\Input;

enum IdentityType: string
{
    case Bvn = 'bvn';
    case Nin = 'nin';

    public function label(): string
    {
        return match ($this) {
            self::Bvn => 'BVN',
            self::Nin => 'NIN',
        };
    }
}
