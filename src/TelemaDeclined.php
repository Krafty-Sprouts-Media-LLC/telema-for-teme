<?php

/**
 * Telema understood one request and said no, such as a keyword already linked elsewhere.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use RuntimeException;

final class TelemaDeclined extends RuntimeException {}
