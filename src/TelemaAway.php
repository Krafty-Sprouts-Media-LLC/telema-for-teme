<?php

/**
 * Telema didn't answer, or couldn't just now. Worth trying again.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use RuntimeException;

final class TelemaAway extends RuntimeException
{
    public static function now(): self
    {
        return new self('Telema didn’t answer. It will be tried again.');
    }
}
