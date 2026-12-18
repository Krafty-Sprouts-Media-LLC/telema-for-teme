<?php

/**
 * Sends one article. Telema being away isn't a failed job: it is tried twice more
 * shortly, and SendWaiting picks up what is left, so nobody's inbox fills up.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Sender;
use KraftySprouts\Telema\TelemaAway;
use KraftySprouts\Telema\TelemaRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

final readonly class SendItem implements JobHandler
{
    public function __construct(private Sender $sender, private Jobs $jobs) {}

    public function handle(JobContext $context): void
    {
        $itemId = (string) ($context->payload()['itemId'] ?? '');
        $try = (int) ($context->payload()['try'] ?? 1);

        try {
            $this->sender->send($itemId);
        } catch (TelemaAway $away) {
            $context->summary($away->getMessage());

            if ($try < 3) {
                $this->jobs->queue('send-item', ['itemId' => $itemId, 'try' => $try + 1], options: new QueueOptions(delaySeconds: 60 * $try, uniqueKey: 'item:'.$itemId));
            }
        } catch (TelemaRefused $refused) {
            // The banner in the admin says this until it is fixed.
            $context->summary($refused->getMessage());
        }
    }
}
