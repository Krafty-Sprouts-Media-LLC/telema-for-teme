<?php

/**
 * The Articles table's Link keyword: looks for the article's keyword again, or links
 * the close one somebody chose.
 *
 * @package TelemaForTeme
 *
 * @since   1.3.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Area;
use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Sender;
use KraftySprouts\Telema\Telema;
use KraftySprouts\Telema\TelemaAway;
use KraftySprouts\Telema\TelemaDeclined;
use KraftySprouts\Telema\TelemaRefused;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

final readonly class ChooseKeyword implements JobHandler
{
    public function __construct(private Telema $telema, private Sender $sender, private ContentReader $content) {}

    public function handle(JobContext $context): void
    {
        // Reading the draft is what checks that this person may change the article.
        $itemId = $this->content->draft((string) ($context->payload()['record'] ?? ''), $context->personId())->item->id;
        $choice = (string) ($context->payload()['choice'] ?? '');

        if (Links::isLinked($itemId)) {
            throw JobFailed::permanently('This article already has a keyword. Unlink it first.');
        }

        try {
            if ($choice !== Area::LOOK) {
                $this->link($itemId, $choice);
            }
            $this->sender->send($itemId, byItself: true);
        } catch (TelemaAway|TelemaRefused|TelemaDeclined $problem) {
            throw JobFailed::permanently($problem->getMessage());
        }

        $keyword = Links::get($itemId)->keyword_title ?? null;
        $close = count(Links::found($itemId));
        $context->summary(match (true) {
            $keyword !== null => 'Linked to “'.$keyword.'”.',
            $close === 0 => 'No keyword has its address or title.',
            $close === 1 => 'No keyword is exactly its address or title. One is close: choose it in the article’s menu.',
            default => "No keyword is exactly its address or title. {$close} are close: choose one in the article’s menu.",
        });
    }

    /** Only a keyword that was offered for this article. */
    private function link(string $itemId, string $id): void
    {
        foreach (Links::found($itemId) as $keyword) {
            if ($keyword['id'] === $id) {
                $this->telema->link($itemId, $id);
                Links::linked($itemId, $id, $keyword['title'], $keyword['status']);

                return;
            }
        }

        throw JobFailed::permanently('That keyword is no longer offered. Look again.');
    }
}
