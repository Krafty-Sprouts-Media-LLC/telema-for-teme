<?php

/**
 * What each side's states are called.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

final class Words
{
    /** The word Telema takes for an article's status in Teme, or null for one it has no word for. */
    public static function state(string $status): ?string
    {
        return match ($status) {
            'draft' => 'DRAFT',
            'review' => 'REVIEW',
            'scheduled' => 'SCHEDULED',
            'published' => 'PUBLISHED',
            default => null,
        };
    }

    /** The words of an address's last part: /travel/national-parks-in-wyoming/ is "national parks in wyoming". */
    public static function address(?string $url): string
    {
        $parts = explode('/', trim((string) parse_url((string) $url, PHP_URL_PATH), '/'));

        return trim(str_replace('-', ' ', rawurldecode(end($parts))));
    }

    /** The text's first words, as many as fit. */
    public static function start(string $text, int $most): string
    {
        $text = trim($text);

        if (mb_strlen($text) <= $most) {
            return $text;
        }
        $cut = mb_substr($text, 0, $most - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space === false ? $cut : mb_substr($cut, 0, $space), ' ,:;-').'…';
    }

    /** The text's last words, as many as fit. */
    public static function end(string $text, int $most): string
    {
        $text = trim($text);

        if (mb_strlen($text) <= $most) {
            return $text;
        }
        $cut = mb_substr($text, 1 - $most);
        $space = mb_strpos($cut, ' ');

        return '…'.ltrim($space === false ? $cut : mb_substr($cut, $space));
    }

    /** A keyword's status as Telema's screens name it. */
    public static function keyword(string $status): string
    {
        return match ($status) {
            'todo' => 'To Do',
            'inProgress' => 'In Progress',
            'pending' => 'Pending',
            'ready' => 'Ready',
            'scheduled' => 'Scheduled',
            'published' => 'Published',
            default => $status === '' ? 'Unknown' : $status,
        };
    }

    public static function tone(string $status): string
    {
        return match ($status) {
            'published' => 'ok',
            'pending' => 'warn',
            'inProgress', 'ready', 'scheduled' => 'info',
            default => 'neutral',
        };
    }
}
