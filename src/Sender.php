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

final readonly class Sender
{
    public function __construct(private Telema $telema, private Options $options) {}

    /**
     * Sends whatever Telema doesn't know yet, and keeps the answer. The
     * newest state is read here, so a burst of changes ends in the right one.
     *
     * @param  bool|null  $byTitle  whether to look for a keyword with the article's title; null follows the setting
     *
     * @throws TelemaAway|TelemaRefused after noting it on the article
     */
    public function send(string $itemId, ?bool $byTitle = null): void
    {
        $row = Links::get($itemId);

        if ($row === null) {
            return;
        }

        try {
            if ($row->deleted) {
                if ($row->task_id !== null) {
                    $this->telema->unlink($itemId);
                }
                Links::forget($itemId);

                return;
            }

            if ($row->task_id === null && (! ($byTitle ?? $this->options->linksByTitle()) || ! $this->linkByTitle($itemId, $row->title))) {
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

    private function linkByTitle(string $itemId, string $title): bool
    {
        if ($title === '') {
            return false;
        }

        try {
            $taskId = $this->telema->linkByTitle($itemId, $title);
        } catch (TelemaDeclined) {
            // No keyword, or more than one, has this title. Nothing to fix.
            Links::tried($itemId, $title);

            return false;
        }

        // The answer holds only the keyword's id, so its own title is looked up.
        $same = array_values(array_filter($this->telema->search($title, unlinked: false), fn (array $k): bool => $k['id'] === $taskId));
        Links::linked($itemId, $taskId, $same[0]['title'] ?? $title, $same[0]['status'] ?? '');

        return true;
    }

    private function sendState(string $itemId): void
    {
        $row = Links::get($itemId);

        if ($row === null || $row->state === null) {
            return;
        }
        if ($row->sent_state === $row->state && $row->sent_url === $row->url) {
            Links::settle($itemId, $row->state, $row->url);

            return;
        }

        $date = $row->state === 'PUBLISHED' && $row->published_at !== null
            ? (new DateTimeImmutable($row->published_at))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
            : null;
        $status = $this->telema->status($itemId, $row->state, $row->url, $date);

        if ($status === null) {
            Links::unlinked($itemId);

            return;
        }

        Links::sent($itemId, $row->state, $row->url, $status);
    }
}
