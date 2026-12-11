<?php

declare(strict_types=1);

namespace PremblyKyc\Result;

use DateTimeImmutable;

/** An HTTP attempt about to be sent (given to the observer before sending). */
final readonly class AttemptStart
{
    public function __construct(
        public Operation $operation,
        /** 1 for the first attempt, 2 for the first retry, and so on. */
        public int $number,
        /** The caller's reference for the logical check (`RequestContext::$checkId`). */
        public ?string $checkId,
        public DateTimeImmutable $startedAt,
    ) {}
}
