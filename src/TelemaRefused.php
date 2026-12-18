<?php

/**
 * The connection itself is wrong: not set up, a bad address, project or secret.
 * Nothing will get through until someone fixes the settings.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use RuntimeException;

final class TelemaRefused extends RuntimeException {}
