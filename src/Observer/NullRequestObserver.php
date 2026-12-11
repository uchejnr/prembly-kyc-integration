<?php

declare(strict_types=1);

namespace PremblyKyc\Observer;

use PremblyKyc\Result\Attempt;
use PremblyKyc\Result\AttemptStart;

final class NullRequestObserver implements RequestObserver
{
    public function attemptStarting(AttemptStart $start): void {}

    public function attemptFinished(Attempt $attempt): void {}
}
