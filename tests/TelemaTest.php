<?php

/**
 * The plugin on a real Teme, through the testing kit, against a stand-in
 * Telema. Run it from a Teme development checkout, never from a live site.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Tests\Support\FakeTelema;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReviewChanged;
use Teme\Contracts\Content\ContentScheduled;
use Teme\Contracts\Content\ItemRef;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Support/FakeTelema.php';

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->telema = new FakeTelema;
    $this->outbound();
    $this->plugin = $this->plugin(dirname(__DIR__))->enable();
    $this->connect = fn (array $with = []) => $this->plugin->changeSettings($with + [
        'telema_url' => 'https://'.FakeTelema::HOST,
        'project_id' => 'prj_1',
        'secret' => FakeTelema::SECRET,
    ], agreeHosts: true);
    // Sends a hook as Teme does. Named as text: a plugin's folder may not import Teme's own classes.
    $this->tell = fn (object $hook) => app('App\\Domain\\Hooks\\HookDispatcher')->notify($hook);
    $this->review = fn (ItemRef $item, string $status, string $change) => ($this->tell)(new ContentReviewChanged(
        new ItemRef($item->id, 'post', $item->title, $status, $status === 'published' ? $item->url : null, $item->language, publishedAt: $item->publishedAt),
        $change,
        null,
    ));
    // Tells the plugin the article is live at this address, with the headline it has.
    $this->live = fn (ItemRef $item, string $url) => ($this->tell)(new ContentPublished(
        new ItemRef($item->id, 'post', $item->title, 'published', $url, $item->language, publishedAt: '2026-12-01T10:00:00+00:00'),
        'r1',
        true,
        new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
        null,
    ));
    $this->row = fn (string $id): ?object => DB::table('telema_links')->where('item_id', $id)->first();
});

it('sends nothing until it is connected, and says so', function (): void {
    $this->telema->keyword('k1', 'Elk season in Utah');
    $this->publish('Elk season in Utah');

    expect($this->telema->calls)->toBe([])
        ->and($this->plugin->runJob('check-connection')->state)->toBe('failed');
});

it('links a draft to the one keyword with its title, and marks it In Progress', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');

    expect($this->telema->links)->toBe([$item->id => 'k1'])
        ->and($this->telema->keywords['k1']['status'])->toBe('inProgress')
        ->and(($this->row)($item->id)->keyword_title)->toBe('Elk season in Utah')
        ->and((bool) ($this->row)($item->id)->waiting)->toBeFalse();
});

it('links an article by its address when its headline is longer than the keyword', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'national parks in wyoming')->keyword('k2', 'national parks in wyoming and montana');
    $item = $this->draft('National Parks in Wyoming: Fees and Best Times to Visit');
    expect($this->telema->links)->toBe([]);

    ($this->live)($item, 'https://example.com/travel/national-parks-in-wyoming/');
    expect($this->telema->links)->toBe([$item->id => 'k1'])
        ->and($this->telema->keywords['k1']['status'])->toBe('published')
        ->and(($this->row)($item->id)->keyword_title)->toBe('national parks in wyoming')
        ->and($this->telema->sent('/status')[0]['url'])->toBe('https://example.com/travel/national-parks-in-wyoming/');
});

it('goes by the address when the title is another keyword’s', function (): void {
    $item = $this->draft('Best hunting dogs');
    ($this->connect)();
    $this->telema->keyword('k1', 'best hunting dogs')->keyword('k2', 'hunting dogs for beginners');
    ($this->live)($item, 'https://example.com/hunting-dogs-for-beginners/');

    expect($this->telema->links)->toBe([$item->id => 'k2']);
});

it('looks for an address once, and never takes a keyword that only looks like it', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'national parks');
    $item = $this->draft('A headline of its own');
    ($this->live)($item, 'https://example.com/national-parks-in-wyoming/');
    $before = count($this->telema->calls);
    ($this->live)($item, 'https://example.com/national-parks-in-wyoming/');

    expect($this->telema->links)->toBe([])->and(count($this->telema->calls))->toBe($before);
});

it('leaves a keyword someone else’s article has, whatever the address says', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'national parks in wyoming');
    $first = $this->draft('National parks in Wyoming');
    $second = $this->draft('Our favourite parks');
    ($this->live)($second, 'https://example.com/national-parks-in-wyoming/');

    expect($this->telema->links)->toBe([$first->id => 'k1']);
});

it('stays unlinked when a draft someone unlinked is published', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'national parks in wyoming');
    $item = $this->draft('National parks in Wyoming');
    $this->plugin->runJob('unlink-keyword', ['itemId' => $item->id]);
    ($this->live)($item, 'https://example.com/national-parks-in-wyoming/');

    expect($this->telema->links)->toBe([]);
});

it('links existing articles by their address too', function (): void {
    $item = $this->publish('National parks in Wyoming');
    ($this->connect)(['auto_link' => false]);
    $this->telema->keyword('k1', 'national parks in wyoming');
    // Its headline grew after it was published; its address stayed.
    DB::table('content_revisions')->where('content_id', $item->id)->update(['title' => 'National Parks in Wyoming: Fees and Tips']);
    $this->plugin->runJob('link-existing');

    expect($this->telema->links)->toBe([$item->id => 'k1']);
});

it('leaves an article alone when no keyword, or more than one, has its title', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Twin title')->keyword('k2', 'Twin title');
    $this->draft('Twin title');
    $this->draft('Nothing like it');

    expect($this->telema->links)->toBe([])->and($this->telema->sent('/status'))->toBe([]);
});

it('sends the address and date on publishing, and draft again on unpublishing', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->publish('Elk season in Utah');
    $published = array_values(array_filter($this->telema->sent('/status'), fn (array $b): bool => $b['status'] === 'PUBLISHED'));

    expect($published)->toHaveCount(1)
        ->and($published[0]['url'])->toBe($item->url)
        ->and(strtotime($published[0]['publishedAt']))->toBeGreaterThan(time() - 600)
        ->and($this->telema->keywords['k1']['status'])->toBe('published');

    $this->unpublish($item);
    expect($this->telema->keywords['k1']['status'])->toBe('inProgress');
});

it('follows an article being scheduled', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    ($this->tell)(new ContentScheduled(
        new ItemRef($item->id, 'post', $item->title, 'scheduled', null, $item->language),
        'r1',
        new DateTimeImmutable('+1 day'),
        null,
    ));

    expect($this->telema->keywords['k1']['status'])->toBe('scheduled');
});

it('does not pull back a keyword moved on in Telema when nothing changed here', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    $this->telema->keywords['k1']['status'] = 'ready';
    $this->plugin->runJob('send-item', ['itemId' => $item->id]);
    $this->plugin->runSchedules(now()->addMinutes(20));

    expect($this->telema->keywords['k1']['status'])->toBe('ready');
});

it('keeps the link in the trash', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    $this->trash($item);

    expect($this->telema->links)->toBe([$item->id => 'k1']);
});

it('unlinks an article deleted for good', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    ($this->tell)(new ContentDeleted($item->id, 'post', $item->title, null));

    expect($this->telema->links)->toBe([])->and(($this->row)($item->id))->toBeNull();
});

it('keeps a change while Telema is away, and sends it on the next round', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    $this->telema->away = true;
    $this->unpublish($this->publish('Elk season in Utah two'));
    Links::remember($item, 'PUBLISHED', true);
    $this->plugin->runJob('send-item', ['itemId' => $item->id]);
    expect((bool) ($this->row)($item->id)->waiting)->toBeTrue()
        ->and(($this->row)($item->id)->error)->toContain('didn’t answer');

    $this->telema->away = false;
    $this->plugin->runSchedules(now()->addMinutes(20));
    expect((bool) ($this->row)($item->id)->waiting)->toBeFalse()
        ->and(($this->row)($item->id)->error)->toBeNull()
        ->and($this->telema->keywords['k1']['status'])->toBe('published');
});

it('stops on a refused secret, then sends what waited once it is fixed', function (): void {
    ($this->connect)(['secret' => 'wrong']);
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    expect(Links::refused())->toBeTrue();

    $before = count($this->telema->calls);
    $this->plugin->runSchedules(now()->addMinutes(20));
    expect(count($this->telema->calls) - $before)->toBeLessThanOrEqual(1);

    ($this->connect)();
    expect(Links::refused())->toBeFalse()->and($this->telema->links)->toBe([$item->id => 'k1']);
});

it('forgets a link Telema no longer has', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    $this->telema->links = [];
    Links::remember($item, 'REVIEW', true);
    $this->plugin->runJob('send-item', ['itemId' => $item->id]);

    expect(($this->row)($item->id)->task_id)->toBeNull()->and((bool) ($this->row)($item->id)->waiting)->toBeFalse();
});

it('follows an article sent for review, and one returned to its writer', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    ($this->review)($item, 'review', ContentReviewChanged::SUBMITTED);
    expect($this->telema->keywords['k1']['status'])->toBe('pending');

    ($this->review)($item, 'draft', ContentReviewChanged::RETURNED);
    expect($this->telema->keywords['k1']['status'])->toBe('inProgress');
});

it('leaves a published article’s keyword alone while an update to it is reviewed', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->publish('Elk season in Utah');
    $before = count($this->telema->sent('/status'));
    ($this->review)($item, 'published', ContentReviewChanged::SUBMITTED);
    ($this->review)($item, 'published', ContentReviewChanged::RETURNED);

    expect($this->telema->keywords['k1']['status'])->toBe('published')
        ->and($this->telema->sent('/status'))->toHaveCount($before);
});

it('changes nothing when an article in review goes to the trash', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    ($this->review)($item, 'review', ContentReviewChanged::SUBMITTED);
    // Teme closes the review and calls the article a draft again, on its way to the trash.
    ($this->review)($item, 'draft', ContentReviewChanged::CLOSED);

    expect($this->telema->keywords['k1']['status'])->toBe('pending');
});

it('links from the panel by exact title, offers the matches otherwise, and unlinks', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah')->keyword('k2', 'Elk season in Idaho');
    $item = $this->draft('My hunting notes');
    $link = fn (string $words) => $this->plugin->runJob('link-keyword', ['itemId' => $item->id, 'values' => ['words' => $words]]);

    $link('elk season');
    expect($this->telema->links)->toBe([])
        ->and(array_column(Links::found($item->id), 'title'))->toBe(['Elk season in Utah', 'Elk season in Idaho']);

    $link('elk season in idaho');
    expect($this->telema->links)->toBe([$item->id => 'k2'])
        ->and($this->telema->keywords['k2']['status'])->toBe('inProgress')
        ->and(Links::found($item->id))->toBe([]);

    expect($link('elk season in utah')->state)->toBe('failed');

    $this->plugin->runJob('unlink-keyword', ['itemId' => $item->id]);
    expect($this->telema->links)->toBe([])->and(($this->row)($item->id)->task_id)->toBeNull();
});

it('does not link again by itself straight after someone unlinks', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    $this->plugin->runJob('unlink-keyword', ['itemId' => $item->id]);
    $this->plugin->runSchedules(now()->addMinutes(20));
    expect($this->telema->links)->toBe([]);
});

it('links articles published before it was connected, with the date each was published', function (): void {
    $one = $this->publish('Elk season in Utah');
    $this->publish('Nothing like it');
    DB::table('contents')->where('id', $one->id)->update(['published_at' => '2024-03-05 10:00:00+00']);
    ($this->connect)(['auto_link' => false]);
    $this->telema->keyword('k1', 'Elk season in Utah');
    $run = $this->plugin->runJob('link-existing');

    expect($run->state)->toBe('finished')
        ->and($run->message)->toContain('1')
        ->and($this->telema->links)->toBe([$one->id => 'k1'])
        ->and($this->telema->sent('/status')[0]['publishedAt'] ?? null)->toBe('2024-03-05T10:00:00Z')
        ->and($this->telema->sent('/status')[0]['url'])->toBe($one->url);
});

it('checks the connection', function (): void {
    ($this->connect)();
    expect($this->plugin->runJob('check-connection'))->state->toBe('finished')->message->toContain('example.com');

    $this->telema->notTelema = true;
    expect($this->plugin->runJob('check-connection'))->state->toBe('failed')->message->toContain('isn’t Telema');
});

it('never stores or sends the secret anywhere but the header', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $this->publish('Elk season in Utah');

    expect(json_encode(DB::table('telema_links')->get()).json_encode($this->telema->calls))->not->toContain(FakeTelema::SECRET);
});

it('shows the keyword in the panel, and a banner while it is not connected', function (): void {
    $item = $this->draft('Elk season in Utah');
    expect($this->plugin->statusChecks())->toHaveCount(1)
        ->and($this->plugin->panel('keyword')->view($item)['status'])->toContain('isn’t connected');

    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Montana');
    $this->plugin->runJob('link-keyword', ['itemId' => $item->id, 'values' => ['words' => 'montana']]);
    $view = $this->plugin->panel('keyword')->view($item);

    expect($this->plugin->statusChecks())->toBe([])
        ->and(array_column($view['rows'], 'value', 'label'))->toMatchArray(['Keyword' => 'Elk season in Montana', 'Status in Telema' => 'In Progress']);
});

it('leaves nothing behind for the next request', function (): void {
    $this->assertWorkerSafe(['/'], requests: 20);
});
