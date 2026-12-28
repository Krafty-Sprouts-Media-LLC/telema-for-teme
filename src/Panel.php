<?php

/**
 * The editor's Telema panel: the article's keyword, or the matches for what was typed.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use DateTimeImmutable;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\PanelRow;
use Teme\Contracts\Editor\PanelView;

final readonly class Panel implements EditorPanel
{
    public function __construct(private Options $options) {}

    public function view(EditorPanelContext $context): PanelView
    {
        if (! $this->options->ready()) {
            return new PanelView('Telema isn’t connected yet.', 'warn');
        }

        $row = Links::get($context->itemId);

        if ($row === null || $row->task_id === null) {
            return $this->unlinked(Links::found($context->itemId));
        }

        $rows = [
            new PanelRow('Keyword', self::short((string) $row->keyword_title, PanelRow::MOST_VALUE)),
            new PanelRow('Status in Telema', Words::keyword((string) $row->keyword_status), Words::tone((string) $row->keyword_status)),
        ];
        if ($row->sent_at !== null) {
            $rows[] = new PanelRow('Last sent', new DateTimeImmutable($row->sent_at));
        }

        return new PanelView(
            $row->error !== null ? self::short($row->error, PanelView::MOST_STATUS) : ($row->waiting ? 'Linked. The latest change is on its way.' : 'Linked.'),
            $row->error !== null ? 'warn' : 'ok',
            rows: $rows,
            rowsHeading: 'Keyword',
        );
    }

    /** This panel suggests nothing, so nothing is ever settled. */
    public function settled(string $suggestionId, bool $used, EditorPanelContext $context): void {}

    /** @param  list<array{id: string, title: string, status: string, exact: bool}>  $found */
    private function unlinked(array $found): PanelView
    {
        if ($found === []) {
            return new PanelView('No keyword linked.');
        }

        return new PanelView(
            count($found) === 1 ? 'One keyword is close. Type it in full, then Link.' : 'More than one keyword could be meant. Type one in full, then Link.',
            'info',
            rows: array_map(fn (array $k): PanelRow => new PanelRow(
                self::short($k['title'], PanelRow::MOST_LABEL),
                Words::keyword($k['status']),
                Words::tone($k['status']),
            ), $found),
            rowsHeading: 'Keywords found',
        );
    }

    private static function short(string $text, int $most): string
    {
        $text = trim($text) === '' ? '(no title)' : trim($text);

        return mb_strlen($text) > $most ? mb_substr($text, 0, $most - 1).'…' : $text;
    }
}
