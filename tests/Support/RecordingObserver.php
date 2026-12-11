<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Support;

use PremblyKyc\Observer\RequestObserver;
use PremblyKyc\Result\Attempt;
use PremblyKyc\Result\AttemptStart;

/** Keeps every observer call, in order, for assertions. */
final class RecordingObserver implements RequestObserver
{
    /** @var list<string> */
    public array $events = [];

    /** @var list<AttemptStart> */
    public array $starts = [];

    /** @var list<Attempt> */
    public array $finished = [];

    public function attemptStarting(AttemptStart $start): void
    {
        $this->events[] = "start#{$start->number}";
        $this->starts[] = $start;
    }

    public function attemptFinished(Attempt $attempt): void
    {
        $this->events[] = "finish#{$attempt->number}:{$attempt->status->value}";
        $this->finished[] = $attempt;
    }
}
