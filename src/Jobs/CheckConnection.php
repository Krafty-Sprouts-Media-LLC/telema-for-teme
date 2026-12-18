<?php

/**
 * The settings page's Check connection.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Telema;
use KraftySprouts\Telema\TelemaAway;
use KraftySprouts\Telema\TelemaRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

final readonly class CheckConnection implements JobHandler
{
    public function __construct(private Telema $telema) {}

    public function handle(JobContext $context): void
    {
        try {
            $name = $this->telema->project();
        } catch (TelemaAway) {
            throw JobFailed::permanently('Telema didn’t answer. Check the address, or try again in a few minutes.');
        } catch (TelemaRefused $refused) {
            throw JobFailed::permanently($refused->getMessage());
        }

        Links::clearRefused();
        $context->summary('Connected to '.$name.' in Telema.');
    }
}
