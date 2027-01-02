<?php

/**
 * The plugin's table of articles. Only this class and State use Laravel's query builder.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;
use Teme\Contracts\Content\ItemRef;

final class Links
{
    private const string TABLE = 'telema_links';

    public static function get(string $itemId): ?stdClass
    {
        return DB::table(self::TABLE)->where('item_id', $itemId)->first();
    }

    /** @phpstan-impure sending an article can link it */
    public static function isLinked(string $itemId): bool
    {
        return (self::get($itemId)->task_id ?? null) !== null;
    }

    /** Whether somebody took its keyword away, so that only they or a new title bring one back. */
    public static function isKeptOff(string $itemId): bool
    {
        return (bool) (self::get($itemId)->kept_off ?? false);
    }

    /**
     * Notes where an article is now. Answers whether there is something to
     * tell Telema: a linked article whose state, address, title or planned
     * date changed, or, when articles link by themselves, an unlinked one
     * with a title or an address not tried yet.
     *
     * @param  string|null  $scheduledFor  when a scheduled article goes live; null keeps the date it had
     */
    public static function remember(ItemRef $item, string $state, bool $byItself, ?string $scheduledFor = null): bool
    {
        return DB::transaction(function () use ($item, $state, $byItself, $scheduledFor): bool {
            $row = DB::table(self::TABLE)->where('item_id', $item->id)->lockForUpdate()->first();
            $title = mb_substr(trim($item->title), 0, 512);
            $goesLive = $state === 'SCHEDULED' ? $scheduledFor ?? $row?->scheduled_for : null;
            $waiting = $row !== null && $row->task_id !== null
                ? $row->sent_state !== $state || $row->sent_url !== $item->url || $row->sent_title !== $title || $row->sent_scheduled_for !== $goesLive
                : $byItself && (self::newTitle($row, $title) || self::newAddress($row, $item->url));

            DB::table(self::TABLE)->updateOrInsert(['item_id' => $item->id], [
                'title' => $title,
                'state' => $state,
                'url' => $item->url,
                'scheduled_for' => $goesLive,
                'waiting' => $waiting,
                'updated_at' => now(),
            ] + ($item->publishedAt === null ? [] : ['published_at' => $item->publishedAt]));

            return $waiting;
        });
    }

    private static function newTitle(?stdClass $row, string $title): bool
    {
        return $title !== '' && ($row === null || $row->tried_title !== $title);
    }

    /** A draft has no address, so its first one is new. Not for an article someone unlinked. */
    private static function newAddress(?stdClass $row, ?string $url): bool
    {
        return $url !== null && ($row === null || (! $row->kept_off && $row->tried_url !== $url));
    }

    /**
     * Another plugin says which keyword an article was written for. Answers whether that is news: a
     * keyword it has stays, and one somebody took away isn't put back by hearing the same words
     * again. It may be said before Teme has told this plugin of the article at all.
     */
    public static function told(ItemRef $item, string $state, string $keyword, bool $byItself): bool
    {
        $row = self::get($item->id);

        if ($row !== null && ($row->task_id !== null || ($row->kept_off && $row->told === $keyword))) {
            return false;
        }
        self::remember($item, $state, $byItself);
        self::change($item->id, ['told' => $keyword, 'waiting' => $byItself]);

        return true;
    }

    /** The article is gone for good: what's left is to tell Telema. */
    public static function deleted(string $itemId): bool
    {
        return DB::table(self::TABLE)->where('item_id', $itemId)
            ->update(['deleted' => true, 'waiting' => true, 'updated_at' => now()]) > 0;
    }

    public static function forget(string $itemId): void
    {
        DB::table(self::TABLE)->where('item_id', $itemId)->delete();
    }

    public static function linked(string $itemId, string $taskId, string $keyword, string $status): void
    {
        self::change($itemId, [
            'task_id' => $taskId,
            'keyword_title' => mb_substr($keyword, 0, 512),
            'keyword_status' => $status,
            'sent_state' => null,
            'sent_url' => null,
            'sent_title' => null,
            'sent_scheduled_for' => null,
            'sent_author' => null,
            'writers' => null,
            'unmatched' => null,
            'found' => null,
            'kept_off' => false,
            'error' => null,
            'refused' => false,
        ]);
    }

    /** No keyword any more. Its title counts as tried, so it isn't linked straight back. */
    public static function unlinked(string $itemId): void
    {
        self::change($itemId, [
            'task_id' => null,
            'keyword_title' => null,
            'keyword_status' => null,
            'sent_state' => null,
            'sent_url' => null,
            'tried_title' => DB::raw('title'),
            'kept_off' => true,
            'waiting' => false,
            'error' => null,
            'refused' => false,
        ]);
    }

    /**
     * No keyword is exactly the article's address or title. Keeps the closest, to choose from.
     *
     * @param  list<array{id: string, title: string, status: string, exact: bool}>  $close
     */
    public static function tried(string $itemId, string $title, ?string $url, array $close = []): void
    {
        self::offer($itemId, $close);
        self::change($itemId, ['tried_title' => $title, 'tried_url' => $url, 'error' => null, 'refused' => false]);
        // A title or an address that changed meanwhile is still to be tried.
        DB::table(self::TABLE)->where('item_id', $itemId)->where('title', $title)
            ->whereRaw('url is not distinct from ?', [$url])->update(['waiting' => false]);
    }

    /** @param  stdClass  $row  the article as it was when it was sent */
    public static function sent(stdClass $row, string $status): void
    {
        self::change($row->item_id, [
            'sent_state' => $row->state,
            'sent_url' => $row->url,
            'sent_title' => $row->title,
            'sent_scheduled_for' => $row->scheduled_for,
            'sent_at' => now(),
            'keyword_status' => $status,
            'error' => null,
            'refused' => false,
        ]);
        self::settle($row);
    }

    public static function titleSent(stdClass $row): void
    {
        self::change($row->item_id, ['sent_title' => $row->title, 'error' => null, 'refused' => false]);
    }

    /** @param  array{id: string, name: string}  $author */
    public static function authorSent(string $itemId, array $author, StatusAnswer $answer): void
    {
        self::change($itemId, [
            'sent_author' => $author['id'],
            'writers' => $answer->writers === null ? null : mb_substr(implode(', ', $answer->writers), 0, 300),
            'unmatched' => $answer->matched ? null : $author['name'],
            'keyword_status' => $answer->status,
            'error' => null,
            'refused' => false,
        ]);
    }

    /** Nothing left to send, unless the article changed while a send was on its way. */
    public static function settle(stdClass $row): void
    {
        DB::table(self::TABLE)->where('item_id', $row->item_id)->where('state', $row->state)->where('title', $row->title)
            ->whereRaw('url is not distinct from ?', [$row->url])
            ->whereRaw('scheduled_for is not distinct from ?', [$row->scheduled_for])
            ->update(['waiting' => false]);
    }

    public static function failed(string $itemId, string $why, bool $refused = false, bool $waits = true): void
    {
        self::change($itemId, ['error' => mb_substr($why, 0, 300), 'refused' => $refused, 'waiting' => $waits]);
    }

    /** @param  list<array{id: string, title: string, status: string, exact: bool}>  $keywords */
    public static function offer(string $itemId, array $keywords): void
    {
        self::change($itemId, ['found' => $keywords === [] ? null : json_encode(array_slice($keywords, 0, 10), JSON_THROW_ON_ERROR)]);
    }

    /** @return list<array{id: string, title: string, status: string, exact: bool}> */
    public static function found(string $itemId): array
    {
        $row = self::get($itemId);

        return $row === null ? [] : self::close($row);
    }

    /** @return list<array{id: string, title: string, status: string, exact: bool}> the keywords offered for an article with none */
    public static function close(stdClass $row): array
    {
        return $row->task_id === null && is_string($row->found) ? json_decode($row->found, true, 8, JSON_THROW_ON_ERROR) : [];
    }

    /** @return array{linked: int, none: int, waiting: int, choose: int} */
    public static function counts(): array
    {
        $row = DB::table(self::TABLE)->where('deleted', false)->selectRaw(
            'count(task_id) as linked, '
            .'count(*) filter (where task_id is null and found is null) as none, '
            .'count(*) filter (where waiting) as waiting, '
            .'count(*) filter (where task_id is null and found is not null) as choose',
        )->first();

        return [
            'linked' => (int) ($row->linked ?? 0),
            'none' => (int) ($row->none ?? 0),
            'waiting' => (int) ($row->waiting ?? 0),
            'choose' => (int) ($row->choose ?? 0),
        ];
    }

    /**
     * One page of the articles whose title or keyword holds these words, the
     * last changed first.
     *
     * @param  string  $keyword  linked, none or choose; anything else means all
     *
     * @return array{list<stdClass>, int} the page, and how many there are in all
     */
    public static function page(string $search, string $keyword, int $page, int $perPage): array
    {
        $like = '%'.addcslashes(trim($search), '\\%_').'%';
        $query = DB::table(self::TABLE)->where('deleted', false)
            ->when(trim($search) !== '', fn (Builder $q) => $q->where(
                fn (Builder $either) => $either->where('title', 'ilike', $like)->orWhere('keyword_title', 'ilike', $like),
            ))
            ->when($keyword === 'linked', fn (Builder $q) => $q->whereNotNull('task_id'))
            ->when($keyword === 'none', fn (Builder $q) => $q->whereNull('task_id')->whereNull('found'))
            ->when($keyword === 'choose', fn (Builder $q) => $q->whereNull('task_id')->whereNotNull('found'));

        return [
            array_values($query->clone()->orderByDesc('updated_at')->orderBy('item_id')->forPage($page, $perPage)->get()->all()),
            $query->count(),
        ];
    }

    /** @return list<string> articles with something to send, longest waiting first */
    public static function waiting(int $limit): array
    {
        return array_values(DB::table(self::TABLE)->where('waiting', true)->orderBy('updated_at')->limit($limit)->pluck('item_id')->all());
    }

    /** Whether Telema refused the connection itself, not one article. */
    public static function refused(): bool
    {
        return DB::table(self::TABLE)->where('refused', true)->exists();
    }

    public static function clearRefused(): void
    {
        DB::table(self::TABLE)->where('refused', true)->update(['refused' => false, 'error' => null]);
    }

    /** @return list<stdClass> the articles last sent, newest first */
    public static function latest(int $limit): array
    {
        return array_values(DB::table(self::TABLE)->where('deleted', false)->whereNotNull('sent_at')->orderByDesc('sent_at')->limit($limit)->get()->all());
    }

    /** @param  array<string, mixed>  $values */
    private static function change(string $itemId, array $values): void
    {
        DB::table(self::TABLE)->where('item_id', $itemId)->update($values + ['updated_at' => now()]);
    }
}
