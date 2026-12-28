<?php

/**
 * The plugin's second table, one row: how the connection is, and how far
 * linking existing articles has come. The plugin's page reads it.
 *
 * @package TelemaForTeme
 *
 * @since   1.3.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class State
{
    public const string ANSWERED = 'answered';

    public const string AWAY = 'away';

    public const string REFUSED = 'refused';

    private const string TABLE = 'telema_state';

    /** A run that has said nothing for this long was cut off, so it can be started again. */
    private const int QUIET_MINUTES = 10;

    private function __construct(
        public ?string $project,
        public ?string $went,
        public ?Carbon $answeredAt,
        public bool $running,
        public ?int $seen,
        public int $linked,
        public ?int $total,
        public ?string $problem,
    ) {}

    public static function now(): self
    {
        $row = DB::table(self::TABLE)->where('id', 1)->first();
        $at = $row?->run_at === null ? null : Carbon::parse($row->run_at);

        return new self(
            $row->project ?? null,
            $row->went ?? null,
            $row?->answered_at === null ? null : Carbon::parse($row->answered_at),
            $row !== null && $row->running && $at !== null && $at->isAfter(now()->subMinutes(self::QUIET_MINUTES)),
            $row?->run_seen === null ? null : (int) $row->run_seen,
            (int) ($row->run_linked ?? 0),
            $row?->run_total === null ? null : (int) $row->run_total,
            $row->run_problem ?? null,
        );
    }

    /** Notes how a request went: ANSWERED, AWAY or REFUSED. */
    public static function went(string $how): void
    {
        self::change(['went' => $how] + ($how === self::ANSWERED ? ['answered_at' => now()] : []));
    }

    public static function project(string $name): void
    {
        self::change(['project' => mb_substr($name, 0, 200)]);
    }

    /** The settings changed: what was known of the connection may be another one's. */
    public static function forgetConnection(): void
    {
        self::change(['project' => null, 'went' => null, 'answered_at' => null]);
    }

    public static function runStarted(int $total): void
    {
        self::change(['running' => true, 'run_seen' => 0, 'run_linked' => 0, 'run_total' => $total, 'run_problem' => null, 'run_at' => now()]);
    }

    public static function runAt(int $seen, int $linked): void
    {
        self::change(['running' => true, 'run_seen' => $seen, 'run_linked' => $linked, 'run_at' => now()]);
    }

    public static function runEnded(?string $problem = null): void
    {
        self::change(['running' => false, 'run_problem' => $problem === null ? null : mb_substr($problem, 0, 300), 'run_at' => now()]);
    }

    /** @param  array<string, mixed>  $values */
    private static function change(array $values): void
    {
        DB::table(self::TABLE)->updateOrInsert(['id' => 1], $values);
    }
}
