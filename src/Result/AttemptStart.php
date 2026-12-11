<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

use DateTimeImmutable;

final readonly class AttemptStart
{
    public function __construct(
        public Operation $operation,
        public int $number,
        public ?string $checkId,
        public DateTimeImmutable $startedAt,
    ) {}
}
