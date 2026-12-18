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
