<?php

/**
 * What the editor's Keyword pane shows and does: whether the open article is linked, the
 * closest keywords when it isn't, and Link and Unlink. Teme has already checked that the
 * person may edit the article.
 *
 * @package TelemaForTeme
 *
 * @since   1.4.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use DateTimeImmutable;
use DateTimeInterface;
use stdClass;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Plugins\ActionAnswer;

final readonly class Pane
{
    public const string PAGE = 'keyword';

    /** The most keywords listed at once. Teme takes an answer of up to 4 KB. */
    private const int CLOSEST = 5;

    private const int FOUND = 8;

    private const int MOST_TITLE = 160;

    public function __construct(
        private Telema $telema,
        private Options $options,
        private ContentReader $content,
        private Jobs $jobs,
        private Sender $sender,
    ) {}

    /**
     * Read each time the pane opens, so it asks Telema nothing.
     *
     * @return array<string, mixed>
     */
    public function props(PageRequest $request): array
    {
        if (! $this->options->ready()) {
            return ['state' => 'off'];
        }

        $article = $this->article($request);

        if (! $this->options->covers($article->item->type)) {
            return ['state' => 'other'];
        }

        $row = Links::get($article->item->id);

        return $row === null || $row->task_id === null ? ['state' => 'unlinked'] : $this->linked($row, $article);
    }

    /** @param  array<string, mixed>  $input */
    public function act(string $action, array $input, PageRequest $request): ActionAnswer
    {
        try {
            return match ($action) {
                'closest' => ActionAnswer::accepted(['keywords' => $this->closest($this->article($request))]),
                'search' => ActionAnswer::accepted(['keywords' => $this->search(self::text($input, 'words'), $this->article($request))]),
                'link' => $this->link($this->article($request), self::text($input, 'id'), self::text($input, 'title')),
                'unlink' => $this->unlink($this->article($request)),
                'writer' => $this->writer($this->article($request)),
                default => ActionAnswer::refused('That button doesn’t exist.'),
            };
        } catch (TelemaAway) {
            return ActionAnswer::refused('Telema didn’t answer. Try again in a few minutes.');
        } catch (TelemaRefused|TelemaDeclined $problem) {
            return ActionAnswer::refused($problem->getMessage());
        }
    }

    /** @return array<string, mixed> */
    private function linked(stdClass $row, ItemSnapshot $article): array
    {
        return [
            'state' => 'linked',
            'keyword' => $row->keyword_title,
            'status' => Words::keyword((string) $row->keyword_status),
            'tone' => Words::tone((string) $row->keyword_status),
            'same' => mb_strtolower((string) $row->keyword_title) === self::address($article),
            'sent' => $row->sent_at === null ? null : (new DateTimeImmutable($row->sent_at))->format(DateTimeInterface::ATOM),
            'waiting' => (bool) $row->waiting,
            'problem' => $row->error,
            // Null until Telema has said who writes it; empty when nobody does yet.
            'writer' => $row->writers,
            'unmatched' => $row->unmatched,
            'project' => State::now()->project,
        ];
    }

    /** Somebody may have matched the author in Telema since. Answers whether the pane has news. */
    private function writer(ItemSnapshot $article): ActionAnswer
    {
        $before = Links::get($article->item->id);
        $this->sender->askAgain($article->item->id);
        $after = Links::get($article->item->id);

        return ActionAnswer::accepted(['changed' => $before?->unmatched !== $after?->unmatched || $before?->writers !== $after?->writers]);
    }

    /**
     * The free keywords nearest the article's address, then its headline.
     *
     * @return list<array{id: string, title: string, status: string, tone: string, same: bool}>
     */
    private function closest(ItemSnapshot $article): array
    {
        $address = self::address($article);
        $title = trim($article->item->title);
        $found = $address === '' ? [] : $this->telema->search($address);

        if (count($found) < self::CLOSEST && $title !== '') {
            $found = array_values(array_column([...$found, ...$this->telema->search($title)], null, 'id'));
        }

        return $this->list(array_slice($found, 0, self::CLOSEST), $address);
    }

    /**
     * Keywords other articles have are found too: this one may be a rewrite, or a new season.
     *
     * @return list<array{id: string, title: string, status: string, tone: string, same: bool}>
     */
    private function search(string $words, ItemSnapshot $article): array
    {
        return $words === '' ? [] : $this->list(array_slice($this->telema->search($words, unlinked: false), 0, self::FOUND), self::address($article));
    }

    private function link(ItemSnapshot $article, string $id, string $title): ActionAnswer
    {
        $item = $article->item;

        if (! $this->options->covers($item->type)) {
            return ActionAnswer::refused('This kind of content isn’t linked to keywords. Choose which are in the plugin’s settings.');
        }
        if (Links::isLinked($item->id)) {
            return ActionAnswer::refused('This article already has a keyword. Unlink it first.');
        }

        // Its title and status are Telema's own, not what the page sent back.
        $keyword = array_values(array_filter($title === '' ? [] : $this->telema->search($title, unlinked: false), fn (array $k): bool => $k['id'] === $id))[0] ?? null;

        if ($keyword === null) {
            return ActionAnswer::refused('That keyword isn’t in Telema any more. Choose another.');
        }

        $state = Words::state($item->status) ?? 'DRAFT';
        $this->telema->link($item->id, $keyword['id']);
        Links::remember($item, $state, false);
        Links::linked($item->id, $keyword['id'], $keyword['title'], $keyword['status']);
        // Linked now, so this marks its state as still to send, and an outage can't lose it.
        Links::remember($item, $state, false);
        $this->jobs->queue('send-item', ['itemId' => $item->id], options: new QueueOptions(uniqueKey: 'item:'.$item->id));

        return ActionAnswer::accepted(['keyword' => $keyword['title']]);
    }

    private function unlink(ItemSnapshot $article): ActionAnswer
    {
        $this->telema->unlink($article->item->id);
        Links::unlinked($article->item->id);

        return ActionAnswer::accepted();
    }

    private function article(PageRequest $request): ItemSnapshot
    {
        $id = $request->query['item'] ?? null;

        return $this->content->draft(is_string($id) ? $id : '', $request->personId);
    }

    /** The words of the article's address. A draft has the one it will get. */
    private static function address(ItemSnapshot $article): string
    {
        return mb_strtolower(Words::address($article->item->url ?? '/'.$article->slug));
    }

    /**
     * @param  list<array{id: string, title: string, status: string, exact: bool}>  $keywords
     *
     * @return list<array{id: string, title: string, status: string, tone: string, same: bool}>
     */
    private function list(array $keywords, string $address): array
    {
        return array_map(fn (array $k): array => [
            'id' => $k['id'],
            'title' => mb_substr($k['title'], 0, self::MOST_TITLE),
            'status' => Words::keyword($k['status']),
            'tone' => Words::tone($k['status']),
            'same' => $address !== '' && mb_strtolower($k['title']) === $address,
        ], $keywords);
    }

    /** @param  array<string, mixed>  $input */
    private static function text(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? mb_substr(trim($input[$key]), 0, 512) : '';
    }
}
