<?php

/**
 * The panel's Link: finds the keyword someone typed and links it, or leaves the
 * matches for the panel to list.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Sender;
use KraftySprouts\Telema\Telema;
use KraftySprouts\Telema\TelemaAway;
use KraftySprouts\Telema\TelemaDeclined;
use KraftySprouts\Telema\TelemaRefused;
use KraftySprouts\Telema\Words;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

final readonly class LinkKeyword implements JobHandler
{
    public function __construct(private Telema $telema, private Sender $sender, private ContentReader $content) {}

    public function handle(JobContext $context): void
    {
        $itemId = (string) ($context->payload()['itemId'] ?? '');
        $values = $context->payload()['values'] ?? [];
        $item = $this->content->draft($itemId, $context->personId())->item;
        $typed = trim((string) (is_array($values) ? ($values['words'] ?? '') : ''));
        $words = $typed !== '' ? $typed : trim($item->title);

        if ((Links::get($itemId)->task_id ?? null) !== null) {
            throw JobFailed::permanently('This article already has a keyword. Unlink it first.');
        }
        if ($words === '') {
            throw JobFailed::permanently('Type some of the keyword’s words, or give the article a title.');
        }

        Links::remember($item, Words::state($item->status) ?? 'DRAFT', false);

        try {
            $found = $this->telema->search($words);
            $exact = array_values(array_filter($found, fn (array $k): bool => $k['exact']));
            // One exact title is the one meant. So is a single match for words someone typed.
            $keyword = count($exact) === 1 ? $exact[0] : ($typed !== '' && count($found) === 1 ? $found[0] : null);

            if ($keyword === null) {
                Links::offer($itemId, $found);
                $context->summary($found === [] ? 'No free keyword matches that.' : count($found).' keywords match. Type one in full to link it.');

                return;
            }

            $this->telema->link($itemId, $keyword['id']);
            Links::linked($itemId, $keyword['id'], $keyword['title'], $keyword['status']);
            $this->sender->send($itemId);
            $context->summary('Linked to “'.$keyword['title'].'”.');
        } catch (TelemaAway|TelemaRefused|TelemaDeclined $problem) {
            throw JobFailed::permanently($problem->getMessage());
        }
    }
}
