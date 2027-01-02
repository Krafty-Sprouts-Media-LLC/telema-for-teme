<?php

/**
 * Brings Telema up to date with one article: links it when it can, then sends its state.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use DateTimeImmutable;
use DateTimeZone;
use stdClass;

final readonly class Sender
{
    public function __construct(private Telema $telema, private Options $options, private Bylines $bylines) {}

    /**
     * Sends whatever Telema doesn't know yet, and keeps the answer. The
     * newest state is read here, so a burst of changes ends in the right one.
     *
     * @param  bool|null  $byItself  whether to look for the article's keyword; null follows the setting
     *
     * @throws TelemaAway|TelemaRefused after noting it on the article
     */
    public function send(string $itemId, ?bool $byItself = null): void
    {
        $row = Links::get($itemId);

        if ($row === null) {
            return;
        }

        try {
            if ($row->deleted) {
                // The keyword remembers the article. A Telema before 0.106 can only have it unlinked.
                if ($row->task_id !== null && $this->telema->status($itemId, Telema::DELETED, null, null)?->ignored) {
                    $this->telema->unlink($itemId);
                }
                Links::forget($itemId);

                return;
            }

            if ($row->task_id === null && (! ($byItself ?? $this->options->linksByItself()) || ! $this->findKeyword($row))) {
                return;
            }

            $this->sendState($itemId);
        } catch (TelemaAway $away) {
            Links::failed($itemId, $away->getMessage());

            throw $away;
        } catch (TelemaRefused $refused) {
            Links::failed($itemId, $refused->getMessage(), refused: true);

            throw $refused;
        } catch (TelemaDeclined $declined) {
            Links::failed($itemId, $declined->getMessage(), waits: false);
        }
    }

    /**
     * Links the keyword the article was written for, when another plugin said which. Or else the one
     * its address spells out, or the one with its title: a draft has no address yet.
     */
    private function findKeyword(stdClass $row): bool
    {
        [$itemId, $title, $url] = [$row->item_id, $row->title, $row->url];

        if ($this->linkByTitle($itemId, (string) $row->told)) {
            return true;
        }

        $words = Words::address($url);
        $byAddress = $words === '' ? [] : $this->telema->search($words);

        if ($this->linkOne($itemId, $byAddress) || $this->linkByTitle($itemId, $title)) {
            return true;
        }
        Links::tried($itemId, $title, $url, $byAddress !== [] || $title === '' ? $byAddress : $this->telema->search($title));

        return false;
    }

    private function linkByTitle(string $itemId, string $title): bool
    {
        if ($title === '') {
            return false;
        }

        try {
            $taskId = $this->telema->linkByTitle($itemId, $title);
        } catch (TelemaDeclined) {
            // No keyword, or more than one, has this title. Nothing to fix.
            return false;
        }

        // The answer holds only the keyword's id, so its own title is looked up.
        $same = array_values(array_filter($this->telema->search($title, unlinked: false), fn (array $k): bool => $k['id'] === $taskId));
        Links::linked($itemId, $taskId, $same[0]['title'] ?? $title, $same[0]['status'] ?? '');

        return true;
    }

    /**
     * Links the one keyword that is the address's very words, when no other is.
     *
     * @param  list<array{id: string, title: string, status: string, exact: bool}>  $found
     */
    private function linkOne(string $itemId, array $found): bool
    {
        $same = array_values(array_filter($found, fn (array $k): bool => $k['exact']));

        if (count($same) !== 1) {
            return false;
        }

        try {
            $this->telema->link($itemId, $same[0]['id']);
        } catch (TelemaDeclined) {
            // Another article took it a moment ago.
            return false;
        }
        Links::linked($itemId, $same[0]['id'], $same[0]['title'], $same[0]['status']);

        return true;
    }

    private function sendState(string $itemId): void
    {
        $row = Links::get($itemId);

        if ($row === null || $row->state === null) {
            return;
        }

        $author = $row->state === 'PUBLISHED' ? $this->bylines->of($itemId) : null;

        if ($row->sent_state === $row->state && $row->sent_url === $row->url && $row->sent_scheduled_for === $row->scheduled_for) {
            // Sent once, and again while nobody in Telema is matched to them: somebody may have been since.
            $news = $author !== null && ($author['id'] !== $row->sent_author || $row->unmatched !== null);

            if ($news || $row->sent_title !== $row->title) {
                $this->sendDetails($row, $news ? $author : null);
            }
            Links::settle($row);

            return;
        }

        $date = $row->state === 'PUBLISHED' && $row->published_at !== null
            ? (new DateTimeImmutable($row->published_at))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
            : null;
        $answer = $this->telema->status($itemId, $row->state, $row->url, $date, $author, $row->title, $row->scheduled_for);

        if ($answer === null) {
            Links::unlinked($itemId);

            return;
        }

        Links::sent($row, $answer->status);

        if ($author !== null) {
            Links::authorSent($itemId, $author, $answer);
        }
    }

    /**
     * Asks Telema again about an article whose author nobody there was matched to.
     *
     * @throws TelemaAway|TelemaRefused|TelemaDeclined
     */
    public function askAgain(string $itemId): void
    {
        $author = $this->bylines->of($itemId);
        $row = Links::get($itemId);

        if ($author !== null && $row !== null && $row->task_id !== null) {
            $this->sendDetails($row, $author);
        }
    }

    /**
     * Says what an article is called now, and who wrote it, when Telema already has its status. The
     * status isn't sent again: that would take back a move somebody made in Telema.
     *
     * @param  array{id: string, name: string}|null  $author
     */
    private function sendDetails(stdClass $row, ?array $author): void
    {
        $answer = $this->telema->status($row->item_id, Telema::ONLY_AUTHOR, null, null, $author, $row->title);

        if ($answer === null) {
            Links::unlinked($row->item_id);

            return;
        }

        Links::titleSent($row);

        if ($author !== null) {
            Links::authorSent($row->item_id, $author, $answer);
        }
    }
}
