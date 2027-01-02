<?php

/**
 * What Telema answers to a status: where the keyword is now, and who writes it.
 *
 * @package TelemaForTeme
 *
 * @since   1.5.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

final readonly class StatusAnswer
{
    /**
     * @param  list<string>|null  $writers  the keyword's writers; null when Telema doesn't say, as before 0.105
     * @param  bool  $matched  whether Telema knows who the author sent with it is
     * @param  bool  $ignored  whether Telema has no use for the word it was sent
     */
    public function __construct(public string $status, public ?array $writers = null, public bool $matched = true, public bool $ignored = false) {}

    /** @param  array<array-key, mixed>  $data */
    public static function from(array $data): self
    {
        $writers = $data['writers'] ?? null;
        $author = $data['author'] ?? null;

        return new self(
            (string) ($data['status'] ?? ''),
            is_array($writers) ? array_values(array_filter($writers, is_string(...))) : null,
            ! is_array($author) || ($author['matched'] ?? true) === true,
            ($data['ignored'] ?? false) === true,
        );
    }
}
