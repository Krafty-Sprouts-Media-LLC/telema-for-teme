<?php

/**
 * Overview's Link existing articles: one page of published articles a run,
 * each linked when exactly one keyword has its title or its address.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Options;
use KraftySprouts\Telema\Sender;
use KraftySprouts\Telema\State;
use KraftySprouts\Telema\TelemaAway;
use KraftySprouts\Telema\TelemaRefused;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;
use Teme\Contracts\Jobs\Jobs;

final readonly class LinkExisting implements JobHandler
{
    private const int PAGE = 100;

    public function __construct(private ContentReader $content, private Sender $sender, private Options $options, private Jobs $jobs) {}

    public function handle(JobContext $context): void
    {
        $payload = $context->payload();
        $after = is_string($payload['after'] ?? null) ? $payload['after'] : null;
        $seen = (int) ($payload['seen'] ?? 0);
        $linked = (int) ($payload['linked'] ?? 0);

        if ($this->options->types() === []) {
            throw JobFailed::permanently('Choose which content types to link first.');
        }

        $page = $this->content->published(new ItemQuery(types: $this->options->types(), after: $after, limit: self::PAGE));

        foreach ($page->items as $done => $item) {
            $context->progress($done, count($page->items), $item->title);

            $already = Links::isLinked($item->id);

            // One that's linked is looked at too: its author may not have been sent yet.
            if ($already || ! Links::isKeptOff($item->id)) {
                Links::remember($item, 'PUBLISHED', false);

                try {
                    $this->sender->send($item->id, byItself: true);
                } catch (TelemaAway|TelemaRefused $problem) {
                    State::runEnded($problem->getMessage());

                    throw JobFailed::permanently("{$problem->getMessage()} {$linked} linked so far; run it again to go on.");
                }
                $linked += ! $already && Links::isLinked($item->id) ? 1 : 0;
            }
            State::runAt(++$seen, $linked);
        }

        if ($page->next === null) {
            State::runEnded();
        } else {
            $this->jobs->queue('link-existing', ['after' => $page->next, 'seen' => $seen, 'linked' => $linked]);
        }
        $context->summary("Looked at {$seen} articles and linked {$linked}.".($page->next === null ? '' : ' Going on with the rest.'));
    }
}
