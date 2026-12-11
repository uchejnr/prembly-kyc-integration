<?php

declare(strict_types=1);

namespace PremblyKyc\Exception;

use InvalidArgumentException;

/**
 * Input that must never reach Prembly (a malformed identity number or
 * image). Thrown before any HTTP request, so it never costs a credit. The
 * message never contains the rejected value.
 */
final class InvalidInput extends InvalidArgumentException {}
