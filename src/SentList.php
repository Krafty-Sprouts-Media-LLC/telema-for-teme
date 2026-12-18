<?php

/**
 * The settings page's list of the latest exchanges with Telema.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use DateTimeImmutable;
use DateTimeZone;
use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\PluginList;
use stdClass;

final readonly class SentList implements PluginList
{
    public function rows(int $limit): array
    {
        return array_map(fn (stdClass $row): array => [
            'article' => Cell::text((string) $row->title),
            'keyword' => Cell::text((string) ($row->keyword_title ?? 'Not linked')),
            'status' => Cell::badge(Words::keyword((string) $row->keyword_status), Words::tone((string) $row->keyword_status)),
            'when' => Cell::text((new DateTimeImmutable($row->sent_at))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i').' UTC'),
            'answer' => Cell::text((string) ($row->error ?? 'OK')),
        ], Links::latest($limit));
    }
}
