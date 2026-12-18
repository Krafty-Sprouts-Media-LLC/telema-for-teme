<?php

/**
 * The plugin's table. The only class that uses Laravel's query builder.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use DateTimeInterface;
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

    /**
     * Notes where an article is now. Answers whether there is something to
     * tell Telema: a linked article whose state or address changed, or, when
     * linking by title, an unlinked one with a title not tried yet.
     */
    public static function remember(ItemRef $item, string $state, bool $byTitle, ?DateTimeInterface $publishedAt = null): bool
    {
        return DB::transaction(function () use ($item, $state, $byTitle, $publishedAt): bool {
            $row = DB::table(self::TABLE)->where('item_id', $item->id)->lockForUpdate()->first();
            $title = mb_substr(trim($item->title), 0, 512);
            $waiting = $row !== null && $row->task_id !== null
                ? $row->sent_state !== $state || $row->sent_url !== $item->url
                : $byTitle && $title !== '' && ($row === null || $row->tried_title !== $title);

            DB::table(self::TABLE)->updateOrInsert(['item_id' => $item->id], [
                'title' => $title,
                'state' => $state,
                'url' => $item->url,
                'waiting' => $waiting,
                'updated_at' => now(),
            ] + ($publishedAt === null ? [] : ['published_at' => $publishedAt]));

            return $waiting;
        });
    }

    /** The article is gone for good: what's left is to unlink it. */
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
            'found' => null,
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
            'waiting' => false,
            'error' => null,
            'refused' => false,
        ]);
    }

    public static function tried(string $itemId, string $title): void
    {
        self::change($itemId, ['tried_title' => $title, 'error' => null, 'refused' => false]);
        // A title that changed meanwhile is still to be tried.
        DB::table(self::TABLE)->where('item_id', $itemId)->where('title', $title)->update(['waiting' => false]);
    }

    public static function sent(string $itemId, string $state, ?string $url, string $status): void
    {
        self::change($itemId, [
            'sent_state' => $state,
            'sent_url' => $url,
            'sent_at' => now(),
            'keyword_status' => $status,
            'error' => null,
            'refused' => false,
        ]);
        self::settle($itemId, $state, $url);
    }

    /** Nothing left to send, unless the article changed while a send was on its way. */
    public static function settle(string $itemId, string $state, ?string $url): void
    {
        DB::table(self::TABLE)->where('item_id', $itemId)->where('state', $state)
            ->whereRaw('url is not distinct from ?', [$url])->update(['waiting' => false]);
    }

    public static function failed(string $itemId, string $why, bool $refused = false, bool $waits = true): void
    {
        self::change($itemId, ['error' => mb_substr($why, 0, 300), 'refused' => $refused, 'waiting' => $waits, 'sent_at' => now()]);
    }

    /** @param  list<array{id: string, title: string, status: string, exact: bool}>  $keywords */
    public static function offer(string $itemId, array $keywords): void
    {
        self::change($itemId, ['found' => $keywords === [] ? null : json_encode(array_slice($keywords, 0, 10), JSON_THROW_ON_ERROR)]);
    }

    /** @return list<array{id: string, title: string, status: string, exact: bool}> */
    public static function found(string $itemId): array
    {
        $found = self::get($itemId)->found ?? null;

        return is_string($found) ? json_decode($found, true, 8, JSON_THROW_ON_ERROR) : [];
    }

    /** @return list<string> articles with something to send, longest waiting first */
    public static function waiting(int $limit): array
    {
        return array_values(DB::table(self::TABLE)->where('waiting', true)->orderBy('updated_at')->limit($limit)->pluck('item_id')->all());
    }

    /** @return list<string> articles last seen in review */
    public static function inReview(): array
    {
        return array_values(DB::table(self::TABLE)->where('state', 'REVIEW')->where('deleted', false)->limit(500)->pluck('item_id')->all());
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

    /** @return list<stdClass> the latest exchanges, newest first */
    public static function latest(int $limit): array
    {
        return array_values(DB::table(self::TABLE)->whereNotNull('sent_at')->orderByDesc('sent_at')->limit($limit)->get()->all());
    }

    /** @param  array<string, mixed>  $values */
    private static function change(string $itemId, array $values): void
    {
        DB::table(self::TABLE)->where('item_id', $itemId)->update($values + ['updated_at' => now()]);
    }
}
