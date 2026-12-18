<?php

/**
 * Every five minutes: notes articles sent for review and those that left it. Teme
 * tells plugins about neither (temecms/teme#1220).
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Options;
use KraftySprouts\Telema\Words;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\QueueQuery;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;

final readonly class CheckReviews implements JobHandler
{
    public function __construct(private ContentReader $content, private Options $options, private Jobs $jobs) {}

    public function handle(JobContext $context): void
    {
        if (! $this->options->ready() || $this->options->types() === []) {
            return;
        }

        $person = $context->personId();
        $seen = [];
        $after = null;

        do {
            $page = $this->content->queue(new QueueQuery(statuses: ['review'], types: $this->options->types(), after: $after, limit: 200), $person);

            foreach ($page->items as $queued) {
                $seen[$queued->item->id] = true;
                $this->note($queued->item);
            }
            $after = $page->next;
        } while ($after !== null);

        foreach (Links::inReview() as $itemId) {
            if (isset($seen[$itemId])) {
                continue;
            }

            try {
                $this->note($this->content->draft($itemId, $person)->item);
            } catch (ReadRefused) {
                // In the trash, or not this person's to read: left as it was.
            }
        }
    }

    private function note(ItemRef $item): void
    {
        $state = Words::state($item->status);

        if ($state !== null && Links::remember($item, $state, $this->options->linksByTitle())) {
            $this->jobs->queue('send-item', ['itemId' => $item->id], options: new QueueOptions(uniqueKey: 'item:'.$item->id));
        }
    }
}
