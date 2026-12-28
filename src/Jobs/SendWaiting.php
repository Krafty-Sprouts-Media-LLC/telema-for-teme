<?php

/**
 * Every fifteen minutes: sends what couldn't be sent. Asks once whether Telema is
 * there first, so an outage costs one request and not one for each article.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Options;
use KraftySprouts\Telema\Telema;
use KraftySprouts\Telema\TelemaAway;
use KraftySprouts\Telema\TelemaRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

final readonly class SendWaiting implements JobHandler
{
    public function __construct(private Telema $telema, private Options $options, private Jobs $jobs) {}

    public function handle(JobContext $context): void
    {
        $waiting = Links::waiting(200);

        // New settings are tried even when nothing waits, so the plugin's page can say what they reach.
        if (($waiting === [] && ($context->payload()['ask'] ?? false) !== true) || ! $this->options->ready()) {
            return;
        }

        try {
            $this->telema->project();
        } catch (TelemaAway|TelemaRefused $problem) {
            $context->summary($problem->getMessage());

            return;
        }

        Links::clearRefused();

        foreach ($waiting as $itemId) {
            $this->jobs->queue('send-item', ['itemId' => $itemId], options: new QueueOptions(uniqueKey: 'item:'.$itemId));
        }
        $context->summary(count($waiting).' waiting to be sent.');
    }
}
