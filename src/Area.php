<?php

/**
 * The plugin's pages: Overview, which it draws from Teme's parts, and Articles, a table.
 *
 * @package TelemaForTeme
 *
 * @since   1.3.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use DateTimeImmutable;
use stdClass;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\DrawsPageParts;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\HasRowById;
use Teme\Contracts\Admin\Part;
use Teme\Contracts\Admin\PartButton;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Content\ItemQuery;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Lists\Cell;

final readonly class Area implements DrawsPageParts, HasRowById, PluginArea
{
    /** The row menu's choice that looks for the keyword again, beside the close ones. */
    public const string LOOK = 'look';

    /** How many articles Overview lists. */
    private const int LATEST = 10;

    /** The most of a title and of a keyword the tables show, so they fit without scrolling. The article's page has both in full. */
    private const int MOST_TITLE = 34;

    private const int MOST_KEYWORD = 32;

    /** The most of a keyword a menu shows: Teme cuts a choice after 24 characters, its number among them. */
    private const int MOST_CHOICE = 20;

    public function __construct(
        private Telema $telema,
        private Options $options,
        private Jobs $jobs,
        private PublishedCounter $counter,
    ) {}

    public function parts(string $page, AreaContext $context): array
    {
        if (! $this->options->ready()) {
            return [Part::nothingYet(
                'Connect this site to Telema',
                'In Telema, open the site’s Settings, choose Direct connection and press Replace secret. Then paste what it shows into Settings here.',
                PartButton::open('Open Settings', 'settings'),
            )];
        }

        $state = State::now();

        return [
            $this->connection($state),
            Part::block('totals'),
            $this->existing($state),
            Part::heading('Last sent to Telema'),
            ...(Links::latest(1) === []
                ? [Part::small('Nothing has been sent yet.')]
                : [Part::block('latest'), Part::text('All articles', 'Search them, and link or unlink their keywords.', PartButton::open('See all articles', 'articles'))]),
        ];
    }

    public function pressed(string $page, string $action, string $value, AreaContext $context): FieldAnswer
    {
        return match ($action) {
            'check-connection', 'try-now' => $this->ask(),
            'link-existing' => $this->linkExisting(),
            default => FieldAnswer::bad('That button doesn’t exist.'),
        };
    }

    public function figures(string $page, string $block, AreaContext $context): array
    {
        return array_map(Figure::number(...), Links::counts());
    }

    /** No page has a chart. */
    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        return new Chart([], []);
    }

    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        if ($record === 'sent') {
            $rows = array_map($this->line(...), Links::latest(self::LATEST));

            // No total, so that Teme shows no number beside Overview.
            return new RowPage($rows);
        }

        [$rows, $total] = Links::page($query->search, $query->filters['keyword'] ?? '', $query->page, $query->perPage);

        return new RowPage(array_map($this->line(...), $rows), $total);
    }

    public function row(string $record, string $id, AreaContext $context): ?Row
    {
        $row = Links::get($id);

        return $row === null || $row->deleted ? null : $this->line($row);
    }

    public function values(string $record, string $id, AreaContext $context): ?array
    {
        $row = Links::get($id);

        return $row === null || $row->deleted ? null : [
            'article' => $row->title,
            'address' => (string) $row->url,
            'keyword' => (string) ($row->keyword_title ?? 'No keyword'),
            'status' => $row->task_id === null ? '' : Words::keyword((string) $row->keyword_status),
            'close' => implode("\n", self::numbered(Links::close($row))),
            'problem' => (string) $row->error,
        ];
    }

    /** Both records are only for reading, so Teme never calls this. */
    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        throw new WriteRefused('Articles are changed in the editor.');
    }

    /** As save(). */
    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        throw new WriteRefused('Articles are changed in the editor.');
    }

    private function connection(State $state): Part
    {
        if ($state->went === State::AWAY) {
            $waiting = Links::counts()['waiting'];

            return Part::text('Telema isn’t answering', match ($waiting) {
                0 => 'Changes are kept, and sent by themselves when it’s back.',
                1 => '1 change is waiting. It’s sent by itself when Telema is back.',
                default => $waiting.' changes are waiting. They’re sent by themselves when it’s back.',
            }, PartButton::press('Try now', 'try-now'));
        }
        if ($state->went === State::REFUSED) {
            return Part::text('Telema refused the connection', 'Check the project id and secret in Settings, then press Check connection.', PartButton::press('Check connection', 'check-connection'));
        }

        return Part::text(
            $state->project === null ? 'Telema' : 'Connected to '.$state->project,
            $state->answeredAt === null ? 'The connection hasn’t been checked yet.' : 'Telema last answered '.$state->answeredAt->diffForHumans().'.',
            PartButton::press('Check connection', 'check-connection'),
        );
    }

    private function existing(State $state): Part
    {
        if ($state->running) {
            return Part::text('Linking articles…', $state->seen.' of '.$state->total.' looked at. You can leave this page.');
        }

        $last = match (true) {
            $state->problem !== null => ' Last time it stopped: '.$state->problem,
            $state->seen !== null => " Last time it looked at {$state->seen} and linked {$state->linked}.",
            default => '',
        };

        return Part::text(
            'Link existing articles',
            'Goes through published articles and links each one whose address or title is a keyword.'.$last,
            PartButton::press('Link articles', 'link-existing'),
        );
    }

    /** Asks Telema while the person waits, and sends what was kept when it answers. */
    private function ask(): FieldAnswer
    {
        try {
            $name = $this->telema->project();
        } catch (TelemaAway) {
            return FieldAnswer::bad('Telema didn’t answer. Try again in a few minutes.');
        } catch (TelemaRefused $refused) {
            return FieldAnswer::bad($refused->getMessage());
        }

        Links::clearRefused();
        $this->jobs->queue('send-waiting', options: new QueueOptions(uniqueKey: 'waiting'));

        return FieldAnswer::good('Connected to '.$name.' in Telema.');
    }

    private function linkExisting(): FieldAnswer
    {
        if (! $this->options->ready()) {
            return FieldAnswer::bad('Telema isn’t connected yet.');
        }
        if ($this->options->types() === []) {
            return FieldAnswer::bad('Choose which content types to link in Settings first.');
        }
        if (State::now()->running) {
            return FieldAnswer::bad('It’s already linking articles.');
        }

        State::runStarted($this->counter->countPublished(new ItemQuery(types: $this->options->types())));
        $this->jobs->queue('link-existing', options: new QueueOptions(uniqueKey: 'existing'));

        return FieldAnswer::good('Linking articles. You can leave this page.');
    }

    private function line(stdClass $row): Row
    {
        $linked = $row->task_id !== null;
        $close = Links::close($row);

        $cells = [
            'article' => Cell::text(trim((string) $row->title) === '' ? '(no title)' : Words::start((string) $row->title, self::MOST_TITLE)),
            'status' => match (true) {
                $row->error !== null => Cell::badge('Not sent', 'danger'),
                $linked => Cell::badge(Words::keyword((string) $row->keyword_status), Words::tone((string) $row->keyword_status)),
                $close !== [] => Cell::badge('Choose a keyword', 'warn'),
                default => Cell::badge('No keyword'),
            },
            'keyword' => Cell::text(Words::start((string) $row->keyword_title, self::MOST_KEYWORD)),
        ] + ($row->sent_at === null ? [] : ['sent' => Cell::time(new DateTimeImmutable($row->sent_at))]);

        if (! $this->options->ready()) {
            return new Row($row->item_id, $cells, ['link', 'unlink']);
        }
        if ($linked) {
            return new Row($row->item_id, $cells, ['link']);
        }

        return new Row($row->item_id, $cells, ['unlink'], ['link' => [self::LOOK => 'look again'] + self::numbered($close, self::MOST_CHOICE)]);
    }

    /**
     * The close keywords under their numbers. A menu has room for their last
     * words only, which is where close ones differ; the article's page lists
     * them in full under the same numbers.
     *
     * @param  list<array{id: string, title: string, status: string, exact: bool}>  $close
     * @param  int|null  $most  the most characters of each, or null for all
     *
     * @return array<string, string> by the keyword's id
     */
    private static function numbered(array $close, ?int $most = null): array
    {
        $numbered = [];

        foreach (array_slice($close, 0, Row::MOST_CHOICES - 1) as $at => $keyword) {
            $numbered[$keyword['id']] = ($at + 1).'. '.($most === null ? $keyword['title'] : Words::end($keyword['title'], $most));
        }

        return $numbered;
    }
}
