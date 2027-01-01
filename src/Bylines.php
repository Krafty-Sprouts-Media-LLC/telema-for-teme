<?php

/**
 * Who wrote a published article, as its page tells every reader: the first person it credits.
 * It needs no permission beyond reading content, and never sees an account or an email.
 *
 * @package TelemaForTeme
 *
 * @since   1.5.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ReadRefused;

final readonly class Bylines
{
    public function __construct(private ItemBodyReader $bodies) {}

    /**
     * The author's id and name, or null when readers see none: a draft, a private article, or a
     * Teme before 5, which doesn't say. The id is the address of their page, which stays when
     * their name changes; somebody without a page goes by their name.
     *
     * @return array{id: string, name: string}|null
     */
    public function of(string $itemId): ?array
    {
        try {
            $body = $this->bodies->body($itemId);
        } catch (ReadRefused) {
            return null;
        }

        // Read this way because Teme 4 has neither the property nor the class it holds.
        $first = (get_object_vars($body)['credits'] ?? [])[0] ?? null;
        $credit = is_object($first) ? get_object_vars($first) : [];
        $name = mb_substr(trim((string) ($credit['name'] ?? '')), 0, 200);

        if ($name === '') {
            return null;
        }

        $page = trim((string) parse_url((string) ($credit['address'] ?? ''), PHP_URL_PATH), '/');

        return ['id' => mb_substr($page === '' ? 'name:'.mb_strtolower($name) : $page, 0, 200), 'name' => $name];
    }
}
