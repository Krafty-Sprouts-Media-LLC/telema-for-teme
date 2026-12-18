<?php

/**
 * The banner while Telema isn't connected, or refuses the connection.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use Teme\Contracts\Status\StatusCheck;
use Teme\Contracts\Status\StatusNotice;

final readonly class ConnectionCheck implements StatusCheck
{
    public function __construct(private Options $options) {}

    public function notice(): ?StatusNotice
    {
        if (! $this->options->ready()) {
            return new StatusNotice('warning', 'Telema isn’t connected yet. Add its address, project id and secret.', opensSettings: true);
        }
        if (Links::refused()) {
            return new StatusNotice('error', 'Telema refused the connection, so keywords aren’t being updated. Check the project id and secret.', opensSettings: true);
        }

        return null;
    }
}
