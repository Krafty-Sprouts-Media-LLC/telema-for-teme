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

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\State;
use KraftySprouts\Telema\Tests\Support\FakeTelema;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReviewChanged;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentScheduled;
use Teme\Contracts\Content\ItemBody;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;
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
    // What another plugin says an article is for.
    $this->ask = function (string $id, string $keyword): ActionAnswer {
        ($this->signedIn)((string) $this->admin->id);

        return app('App\\Domain\\Plugins\\Pages\\PluginPages')->running('telema')
            ->handle(new ActionRequest('yenimibo', 'set-keyword', ['itemId' => $id, 'keyword' => $keyword], (string) $this->admin->id));
    };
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
    // The plugin's page as Teme has it, for its administrator.
    $this->admin = $this->person('administrator');
    $this->area = fn (): object => app('App\\Domain\\Plugins\\Area\\PluginAreas')->find('telema')->data;
    $this->context = fn (): AreaContext => new AreaContext((string) $this->admin->id, 'en', 'UTC');
    // What Overview says, as one text.
    $this->overview = fn (): string => json_encode(($this->area)()->parts('overview', ($this->context)()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $this->press = function (string $action): FieldAnswer {
        $input = 'App\\Domain\\Plugins\\Operations\\Input\\PressPartButtonInput';

        return app('App\\Domain\\Plugins\\Operations\\PressPartButton')->execute(new $input('telema', 'overview', $action, '', (string) $this->admin->id));
    };
    // Chooses an action in an article's menu, as the Articles table does.
    $this->choose = function (string $id, string $action, ?string $choice = null, ?string $as = null): void {
        $input = 'App\\Domain\\Plugins\\Operations\\Input\\RunPluginActionInput';
        app('App\\Domain\\Plugins\\Operations\\RunPluginAction')->execute(new $input('telema', $action, $as ?? (string) $this->admin->id, 'plugin.telema.manage', $id, 'article', choice: $choice));
    };
    // The editor's Keyword pane on an article, as its script asks for it: signed in, as in a browser.
    $this->signedIn = fn (string $id) => $this->actingAs(('App\\Models\\User')::query()->findOrFail($id));
    $this->pane = function (string $id): array {
        ($this->signedIn)((string) $this->admin->id);

        return app('App\\Domain\\Plugins\\Pages\\PluginPages')->running('telema')->pageProps('keyword', new PageRequest((string) $this->admin->id, 'en', ['item' => $id]));
    };
    $this->do = function (string $id, string $action, array $input = [], ?string $as = null): ActionAnswer {
        $given = 'App\\Domain\\Plugins\\Operations\\Input\\RunPluginPageActionInput';
        ($this->signedIn)($as ?? (string) $this->admin->id);

        return app('App\\Domain\\Plugins\\Operations\\RunPluginPageAction')->execute(new $given(code: 'telema', page: 'keyword', action: $action, input: $input, actorId: $as ?? (string) $this->admin->id, itemId: $id));
    };
    $this->titles = fn (string $search = '', array $filters = []): array => array_map(
        fn (Row $row): string => (string) $row->cells['article']->value,
        ($this->area)()->rows('article', new TableQuery(1, 25, $search, $filters, null, 'asc'), ($this->context)())->rows,
    );
});

it('sends nothing until it is connected, and says so', function (): void {
    $this->telema->keyword('k1', 'Elk season in Utah');
    $this->publish('Elk season in Utah');

    expect(($this->press)('check-connection')->good)->toBeFalse()
        ->and($this->telema->calls)->toBe([])
        ->and(($this->overview)())->toContain('Connect this site to Telema');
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
        new DateTimeImmutable('2027-01-12 10:00:00', new DateTimeZone('Africa/Lagos')),
        null,
    ));

    expect($this->telema->keywords['k1']['status'])->toBe('scheduled');
    $sent = $this->telema->sent('/status');
    expect(end($sent))->toMatchArray(['status' => 'SCHEDULED', 'title' => 'Elk season in Utah', 'scheduledFor' => '2027-01-12T09:00:00Z']);

    // Another date is news; the same one isn't.
    $again = fn (string $at) => ($this->tell)(new ContentScheduled(new ItemRef($item->id, 'post', $item->title, 'scheduled', null, $item->language), 'r1', new DateTimeImmutable($at), null));
    $again('2027-01-12T09:00:00Z');
    expect($this->telema->sent('/status'))->toHaveCount(count($sent));
    $again('2027-01-14T09:00:00Z');
    expect($this->telema->sent('/status'))->toHaveCount(count($sent) + 1);
});

it('links an article to the keyword another plugin says it is for, whatever it is called', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'roadkill laws in ohio')->keyword('k2', 'deer hunting in ohio');
    $item = $this->draft('Ohio Lets Drivers Keep a Deer They Hit');
    expect($this->telema->links)->toBe([])
        ->and(($this->ask)($item->id, 'Roadkill laws in Ohio')->accepted)->toBeTrue()
        ->and($this->telema->links)->toBe([$item->id => 'k1'])
        ->and(($this->row)($item->id)->keyword_title)->toBe('roadkill laws in ohio');

    // It has one now, so it keeps it, and one taken away isn't put back by the same words.
    ($this->ask)($item->id, 'deer hunting in ohio');
    expect($this->telema->links)->toBe([$item->id => 'k1']);
    $this->plugin->runJob('unlink-keyword', ['itemId' => $item->id]);
    ($this->ask)($item->id, 'Roadkill laws in Ohio');
    expect($this->telema->links)->toBe([]);
});

it('goes by the address and the title when nobody knows the keyword it was told', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'roadkill laws in ohio');
    $item = $this->draft('Ohio Lets Drivers Keep a Deer');
    ($this->ask)($item->id, 'something nobody planned');
    expect($this->telema->links)->toBe([]);
    ($this->live)($item, 'https://example.com/roadkill-laws-in-ohio/');
    expect($this->telema->links)->toBe([$item->id => 'k1']);
});

it('takes a keyword for an article it hasn’t heard of yet', function (): void {
    $item = $this->draft('Ohio Lets Drivers Keep a Deer');
    ($this->connect)();
    $this->telema->keyword('k1', 'roadkill laws in ohio');

    expect(($this->row)($item->id))->toBeNull()
        ->and(($this->ask)($item->id, 'roadkill laws in ohio')->accepted)->toBeTrue()
        ->and($this->telema->links)->toBe([$item->id => 'k1'])
        ->and($this->telema->keywords['k1']['status'])->toBe('inProgress');
});

it('refuses a keyword while it isn’t connected, for content it doesn’t cover, and for no article', function (): void {
    $item = $this->draft('Before it was connected');
    expect(($this->ask)($item->id, 'roadkill laws in ohio')->accepted)->toBeFalse();
    ($this->connect)(['types' => ['page']]);
    expect(($this->ask)($item->id, 'roadkill laws in ohio')->reason)->toContain('isn’t linked to keywords')
        ->and(($this->ask)($item->id, ' ')->accepted)->toBeFalse()
        ->and(($this->ask)('01k5z0f1ed00000000000000zz', 'roadkill laws in ohio')->accepted)->toBeFalse();
});

it('links a rewrite to a keyword that has an article, and a Telema that allows one each says no', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'roadkill laws in ohio');
    $first = $this->draft('Roadkill laws in Ohio');
    $this->telema->old = true;
    $second = $this->draft('Ohio Lets Drivers Keep a Deer');
    ($this->ask)($second->id, 'roadkill laws in ohio');
    expect($this->telema->links)->toBe([$first->id => 'k1']);

    $this->telema->old = false;
    ($this->ask)($second->id, 'roadkill laws in ohio');
    expect($this->telema->links)->toBe([$first->id => 'k1', $second->id => 'k1']);
});

it('sends a new headline without sending the status again', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'elk season in utah');
    $item = $this->draft('Elk season in Utah');
    $this->telema->keywords['k1']['status'] = 'ready';
    ($this->tell)(new ContentSaved(new ItemRef($item->id, 'post', 'Utah Elk Season: What Changed', 'draft', null, $item->language), 'r2', false, null));
    $sent = $this->telema->sent('/status');

    expect(end($sent))->toMatchArray(['status' => 'AUTHOR', 'title' => 'Utah Elk Season: What Changed'])
        ->and($this->telema->keywords['k1']['status'])->toBe('ready')
        ->and((bool) ($this->row)($item->id)->waiting)->toBeFalse();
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

it('says an article went to the trash, keeps its link, and says when it is back', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->publish('Elk season in Utah');
    $this->trash($item);
    $sent = $this->telema->sent('/status');

    expect($this->telema->links)->toBe([$item->id => 'k1'])
        ->and(end($sent)['status'])->toBe('TRASHED')
        ->and($this->telema->keywords['k1']['status'])->toBe('published');

    $this->restore($item);
    $sent = $this->telema->sent('/status');
    expect(end($sent)['status'])->not->toBe('TRASHED');
});

it('says an article was deleted for good, and unlinks it from a Telema that can’t keep it', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah')->keyword('k2', 'Elk season in Idaho');
    $item = $this->draft('Elk season in Utah');
    ($this->tell)(new ContentDeleted($item->id, 'post', $item->title, null));

    expect($this->telema->links)->toBe([$item->id => 'k1'])
        ->and($this->telema->sent('/unlink'))->toBe([])
        ->and(($this->row)($item->id))->toBeNull();

    $other = $this->draft('Elk season in Idaho');
    $this->telema->old = true;
    ($this->tell)(new ContentDeleted($other->id, 'post', $other->title, null));
    expect($this->telema->links)->toBe([$item->id => 'k1'])->and(($this->row)($other->id))->toBeNull();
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

it('says in the editor that an article isn’t linked, with the closest keywords, its address first', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'best camping spots in texas with cabins')->keyword('k2', 'best camping spots in texas')->keyword('k3', 'elk season in utah');
    // Its headline says more than its keyword, as headlines do.
    $item = $this->draft('Best camping spots in Texas');
    DB::table('content_revisions')->where('content_id', $item->id)->update(['title' => '25 Best Camping Spots in Texas: State Parks and Beaches']);
    ($this->choose)($item->id, 'unlink');
    $before = count($this->telema->calls);
    expect(($this->pane)($item->id))->toBe(['state' => 'unlinked'])->and(count($this->telema->calls))->toBe($before);

    $closest = ($this->do)($item->id, 'closest')->data['keywords'];
    expect(array_column($closest, 'title'))->toBe(['best camping spots in texas', 'best camping spots in texas with cabins'])
        ->and(array_column($closest, 'same'))->toBe([true, false])
        ->and($closest[0]['status'])->toBe('In Progress');
});

it('links from the editor in one press, says so, and unlinks', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'elk season in utah')->keyword('k2', 'elk season in idaho');
    $item = $this->draft('My hunting notes');
    $found = ($this->do)($item->id, 'search', ['words' => 'elk season'])->data['keywords'];
    expect(array_column($found, 'id'))->toBe(['k1', 'k2']);

    $answer = ($this->do)($item->id, 'link', ['id' => 'k2', 'title' => 'elk season in idaho']);
    expect($answer->accepted)->toBeTrue()
        ->and($this->telema->links)->toBe([$item->id => 'k2'])
        ->and($this->telema->keywords['k2']['status'])->toBe('inProgress');

    $pane = ($this->pane)($item->id);
    expect($pane)->toMatchArray(['state' => 'linked', 'keyword' => 'elk season in idaho', 'status' => 'In Progress', 'waiting' => false, 'problem' => null])
        ->and($pane['sent'])->not->toBeNull()
        ->and(($this->do)($item->id, 'link', ['id' => 'k1', 'title' => 'elk season in utah'])->accepted)->toBeFalse();

    expect(($this->do)($item->id, 'unlink')->accepted)->toBeTrue()
        ->and($this->telema->links)->toBe([])
        ->and(($this->pane)($item->id)['state'])->toBe('unlinked');
});

it('links from the editor a keyword that has an article, and only by Telema’s own title for it', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'elk season in utah')->keyword('k2', 'elk season in idaho');
    $first = $this->draft('Elk season in Utah');
    $item = $this->draft('My hunting notes');

    // Asked for under a title that isn't its own, then under none.
    expect(($this->do)($item->id, 'link', ['id' => 'k2', 'title' => 'something else'])->reason)->toContain('isn’t in Telema')
        ->and(($this->do)($item->id, 'link')->accepted)->toBeFalse()
        ->and($this->telema->links)->not->toHaveKey($item->id);

    // The first is another article's: a Telema that allows one each says so.
    $this->telema->old = true;
    expect(array_column(($this->do)($item->id, 'search', ['words' => 'elk season'])->data['keywords'], 'id'))->toBe(['k1', 'k2'])
        ->and(($this->do)($item->id, 'link', ['id' => 'k1', 'title' => 'elk season in utah'])->reason)->toContain('already linked');
    $this->telema->old = false;
    expect(($this->do)($item->id, 'link', ['id' => 'k1', 'title' => 'elk season in utah'])->accepted)->toBeTrue()
        ->and($this->telema->links)->toBe([$first->id => 'k1', $item->id => 'k1']);
});

it('says in the editor when Telema doesn’t answer, isn’t connected, or doesn’t cover the content', function (): void {
    $item = $this->draft('My hunting notes');
    expect(($this->pane)($item->id))->toBe(['state' => 'off'])
        ->and(($this->do)($item->id, 'closest')->accepted)->toBeFalse()
        ->and($this->plugin->statusChecks())->toHaveCount(1);

    ($this->connect)(['types' => ['page']]);
    expect(($this->pane)($item->id))->toBe(['state' => 'other']);

    ($this->connect)(['types' => ['post']]);
    $this->telema->away = true;
    expect(($this->do)($item->id, 'closest')->reason)->toContain('didn’t answer')
        ->and($this->plugin->statusChecks())->toBe([]);
});

it('keeps an editor’s link when Telema goes away before its status is sent', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'elk season in utah');
    $item = $this->draft('My hunting notes');
    $this->telema->statusAway = true;
    ($this->do)($item->id, 'link', ['id' => 'k1', 'title' => 'elk season in utah']);
    expect(($this->pane)($item->id))->toMatchArray(['state' => 'linked', 'waiting' => true]);

    $this->telema->statusAway = false;
    $this->plugin->runSchedules(now()->addMinutes(20));
    expect(($this->pane)($item->id))->toMatchArray(['waiting' => false, 'status' => 'In Progress']);
});

it('refuses the pane to someone who may not edit the article', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'elk season in utah');
    $item = $this->draft('My hunting notes');
    $other = $this->person('author');

    expect(fn () => ($this->do)($item->id, 'link', ['id' => 'k1', 'title' => 'elk season in utah'], as: (string) $other->id))->toThrow(AuthorizationException::class)
        ->and($this->telema->links)->toBe([]);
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

it('leaves an article alone that somebody unlinked, until they ask for its keyword', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->publish('Elk season in Utah');
    ($this->choose)($item->id, 'unlink');
    ($this->press)('link-existing');
    expect($this->telema->links)->toBe([]);

    ($this->choose)($item->id, 'link', 'look');
    expect($this->telema->links)->toBe([$item->id => 'k1']);
});

// Teme tells a plugin whose name readers see since 5.0. On an older one no author is sent.
$tellsAuthors = property_exists(ItemBody::class, 'credits');

it('sends who wrote a published article, and never for a draft', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $writer = $this->person('author');
    $this->telema->people = [$writer->name];
    $item = $this->publish('Elk season in Utah', by: $this->admin, options: ['author' => $writer]);
    $sent = $this->telema->sent('/status');
    $drafts = array_filter($sent, fn (array $b): bool => $b['status'] !== 'PUBLISHED');
    $published = array_values(array_filter($sent, fn (array $b): bool => $b['status'] === 'PUBLISHED'));

    expect(array_column($drafts, 'author'))->toBe([])
        ->and($published[0]['author']['name'])->toBe($writer->name)
        ->and($published[0]['author']['id'])->not->toBe('')
        ->and(json_encode($published))->not->toContain('@')
        ->and($this->telema->writers)->toBe(['k1' => $writer->name])
        ->and(($this->pane)($item->id))->toMatchArray(['writer' => $writer->name, 'unmatched' => null]);
})->skip(! $tellsAuthors, 'This Teme doesn’t say who wrote an article.');

it('sends the author of an article linked before, once, and leaves its keyword where it was moved', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->publish('Elk season in Utah');
    // As after an update from a version that sent no author.
    DB::table('telema_links')->where('item_id', $item->id)->update(['sent_author' => null, 'writers' => null, 'unmatched' => null]);
    $this->telema->keywords['k1']['status'] = 'ready';
    $name = array_column($this->telema->sent('/status'), 'author')[0]['name'];
    $this->telema->people = [$name];

    $this->plugin->runJob('link-existing');
    expect($this->telema->writers)->toBe(['k1' => $name])
        ->and($this->telema->keywords['k1']['status'])->toBe('ready')
        ->and(($this->pane)($item->id))->toMatchArray(['writer' => $name, 'status' => 'Ready']);

    $before = count($this->telema->sent('/status'));
    $this->plugin->runJob('link-existing');
    $this->plugin->runJob('send-item', ['itemId' => $item->id]);
    expect($this->telema->sent('/status'))->toHaveCount($before);
})->skip(! $tellsAuthors, 'This Teme doesn’t say who wrote an article.');

it('says in the editor when nobody in Telema is the author, and notices once somebody is', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->publish('Elk season in Utah');
    $name = ($this->pane)($item->id)['unmatched'];
    expect($name)->not->toBeNull()
        ->and(($this->pane)($item->id))->toMatchArray(['writer' => '', 'project' => 'example.com'])
        ->and(($this->do)($item->id, 'writer')->data)->toBe(['changed' => false]);

    $this->telema->people = [$name];
    expect(($this->do)($item->id, 'writer')->data)->toBe(['changed' => true])
        ->and(($this->pane)($item->id))->toMatchArray(['writer' => $name, 'unmatched' => null]);
})->skip(! $tellsAuthors, 'This Teme doesn’t say who wrote an article.');

it('shows no writer while Telema doesn’t say who it is', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');

    expect(($this->pane)($item->id))->toMatchArray(['state' => 'linked', 'writer' => null, 'unmatched' => null]);
});

it('checks the connection', function (): void {
    ($this->connect)();
    expect(($this->press)('check-connection'))->good->toBeTrue()->text->toContain('example.com');

    $this->telema->notTelema = true;
    expect(($this->press)('check-connection'))->good->toBeFalse()->text->toContain('isn’t Telema');
});

it('says on Overview which project it reaches, as soon as it is connected', function (): void {
    ($this->connect)();

    expect(($this->overview)())->toContain('Connected to example.com', 'Telema last answered', 'Nothing has been sent yet.');
});

it('says when Telema is away and how much waits, and sends it on Try now', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    $this->telema->away = true;
    Links::remember($item, 'PUBLISHED', true);
    $this->plugin->runJob('send-item', ['itemId' => $item->id]);
    expect(($this->overview)())->toContain('Telema isn’t answering', '1 change is waiting', 'Try now')
        ->and(($this->press)('try-now')->good)->toBeFalse();

    $this->telema->away = false;
    expect(($this->press)('try-now')->good)->toBeTrue()
        ->and($this->telema->keywords['k1']['status'])->toBe('published')
        ->and(($this->overview)())->toContain('Connected to example.com');
});

it('says when Telema refuses the connection', function (): void {
    ($this->connect)(['secret' => 'wrong']);

    expect(($this->overview)())->toContain('Telema refused the connection');
});

it('links existing articles from Overview, and says how it went', function (): void {
    $one = $this->publish('Elk season in Utah');
    $this->publish('Nothing like it');
    ($this->connect)(['auto_link' => false]);
    $this->telema->keyword('k1', 'Elk season in Utah');

    expect(($this->press)('link-existing')->good)->toBeTrue()
        ->and($this->telema->links)->toBe([$one->id => 'k1'])
        ->and(($this->overview)())->toContain('Last time it looked at 2 and linked 1.');
});

it('shows how far linking has come, and starts it only once', function (): void {
    ($this->connect)();
    State::runStarted(140);
    State::runAt(60, 12);
    expect(($this->overview)())->toContain('60 of 140 looked at')->not->toContain('Link articles')
        ->and(($this->press)('link-existing')->good)->toBeFalse();

    // Cut off without a word: it can be started again.
    $this->travel(11)->minutes();
    expect(($this->overview)())->toContain('Link articles');
});

it('says why linking existing articles stopped', function (): void {
    $this->publish('Elk season in Utah');
    ($this->connect)(['auto_link' => false]);
    $this->telema->away = true;
    expect($this->plugin->runJob('link-existing')->state)->toBe('failed')
        ->and(($this->overview)())->toContain('Last time it stopped: Telema didn’t answer.');
});

it('counts the articles, and lists them by search and by filter', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah')->keyword('k2', 'Bear season in Maine and Vermont');
    $this->draft('Elk season in Utah');
    $this->draft('Bear season in Maine');
    $this->draft('Nothing like it');
    $figures = array_map(fn (array $f): mixed => $f['value'], $this->plugin->area()->figures('overview', 'totals'));

    expect($figures)->toBe(['linked' => 1, 'none' => 1, 'waiting' => 0, 'choose' => 1])
        ->and($this->plugin->area()->rows('article')['total'])->toBe(3)
        ->and(($this->titles)('SEASON'))->toEqualCanonicalizing(['Elk season in Utah', 'Bear season in Maine'])
        ->and(($this->titles)('100%'))->toBe([])
        ->and(($this->titles)('', ['keyword' => 'linked']))->toBe(['Elk season in Utah'])
        ->and(($this->titles)('', ['keyword' => 'none']))->toBe(['Nothing like it'])
        ->and(($this->titles)('', ['keyword' => 'choose']))->toBe(['Bear season in Maine'])
        ->and(array_column($this->plugin->area()->rows('sent')['rows'], 'id'))->toHaveCount(1);
});

it('offers the close keywords in an article’s menu, and links the one chosen', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'national parks in wyoming map')->keyword('k2', 'national parks in wyoming fees');
    $item = $this->draft('National parks in Wyoming');
    $row = $this->plugin->area()->rows('article')['rows'][0];
    expect($row['cells']['status']['value'])->toBe('Choose a keyword')
        ->and($row['unavailable'])->toBe(['unlink'])
        ->and($this->plugin->area()->values('article', $item->id)['close'])->toBe("1. national parks in wyoming map\n2. national parks in wyoming fees");

    // The menu shows how each keyword ends: they start alike.
    expect(array_column($row['choices']['link'], 'label'))->toBe(['look again', '1. …in wyoming map', '2. …in wyoming fees']);

    ($this->choose)($item->id, 'link', 'k2');
    expect($this->telema->links)->toBe([$item->id => 'k2'])
        ->and($this->telema->keywords['k2']['status'])->toBe('inProgress')
        ->and($this->plugin->area()->rows('article')['rows'][0]['unavailable'])->toBe(['link']);

    ($this->choose)($item->id, 'unlink');
    expect($this->telema->links)->toBe([]);
});

it('shortens a long title in the table, and gives it in full on the article’s page', function (): void {
    ($this->connect)();
    $item = $this->draft('National Parks in Wyoming: Fees and Best Times to Visit');

    expect(($this->titles)())->toBe(['National Parks in Wyoming: Fees…'])
        ->and($this->plugin->area()->values('article', $item->id)['article'])->toBe('National Parks in Wyoming: Fees and Best Times to Visit');
});

it('refuses a keyword that was not offered for the article', function (): void {
    ($this->connect)();
    $this->telema->keyword('k9', 'Something else');
    $item = $this->draft('National parks in Wyoming');

    expect(fn () => ($this->choose)($item->id, 'link', 'k9'))->toThrow(ValidationException::class)
        ->and($this->plugin->runJob('choose-keyword', ['record' => $item->id, 'choice' => 'k9'])->state)->toBe('failed')
        ->and($this->telema->links)->toBe([]);
});

it('looks for an article’s keyword again when asked', function (): void {
    ($this->connect)();
    $item = $this->draft('National parks in Wyoming');
    $this->telema->keyword('k1', 'national parks in wyoming');
    ($this->choose)($item->id, 'link', 'look');

    expect($this->telema->links)->toBe([$item->id => 'k1']);
});

it('opens for administrators, and for nobody else until they are given the permission', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $item = $this->draft('Elk season in Utah');
    $user = fn (string $id): object => ('App\\Models\\User')::query()->findOrFail($id);
    $editor = $this->person('editor');

    $this->actingAs($user((string) $editor->id))->get('/admin/plugin/telema/overview')->assertForbidden();
    // A session is one person's, so the next one starts afresh.
    $this->flushSession();

    foreach (['overview', 'articles', 'records/article/'.$item->id] as $page) {
        $this->actingAs($user((string) $this->admin->id))->get('/admin/plugin/telema/'.$page)->assertOk();
    }
    expect(fn () => ($this->choose)($item->id, 'unlink', as: (string) $editor->id))->toThrow(AuthorizationException::class)
        ->and($this->telema->links)->toBe([$item->id => 'k1']);
});

it('never stores or sends the secret anywhere but the header', function (): void {
    ($this->connect)();
    $this->telema->keyword('k1', 'Elk season in Utah');
    $this->publish('Elk season in Utah');

    expect(json_encode(DB::table('telema_links')->get()).json_encode($this->telema->calls))->not->toContain(FakeTelema::SECRET);
});

it('leaves nothing behind for the next request', function (): void {
    $this->assertWorkerSafe(['/'], requests: 20);
});
