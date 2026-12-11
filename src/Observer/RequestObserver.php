<?php

declare(strict_types=1);

namespace PremblyKyc\Observer;

use PremblyKyc\Result\Attempt;
use PremblyKyc\Result\AttemptStart;

/**
 * Exceptions are not caught. If attemptStarting() throws, nothing is sent;
 * if attemptFinished() throws, the request was already made and may have
 * been charged.
 */
interface RequestObserver
{
    public function attemptStarting(AttemptStart $start): void;

    public function attemptFinished(Attempt $attempt): void;
}
