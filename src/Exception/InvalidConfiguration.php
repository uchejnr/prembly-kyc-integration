<?php

declare(strict_types=1);

namespace PremblyKyc\Exception;

use InvalidArgumentException;

/** Missing or unusable settings. The message never contains a key. */
final class InvalidConfiguration extends InvalidArgumentException {}
