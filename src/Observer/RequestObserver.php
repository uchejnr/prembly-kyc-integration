<?php

declare(strict_types=1);

namespace PremblyKyc\Observer;

use PremblyKyc\Result\Attempt;
use PremblyKyc\Result\AttemptStart;

/**
 * Lets the application account for every HTTP attempt, retries included,
 * in its own storage (the package has none). `attemptStarting` runs before
 * the request is sent, `attemptFinished` after its answer (or its absence)
 * is known; each attempt gets exactly one of each, in order.
 *
 * Exceptions are not caught: if `attemptStarting` throws, nothing is sent;
 * if `attemptFinished` throws, the request was already made (and may have
 * been charged), so implementations should record reliably.
 */
interface RequestObserver
{
    public function attemptStarting(AttemptStart $start): void;

    public function attemptFinished(Attempt $attempt): void;
}
