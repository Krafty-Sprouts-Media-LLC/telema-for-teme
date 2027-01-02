<?php

/**
 * Links articles to their keywords in Telema, and keeps each keyword's status right.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use DateTimeZone;
use KraftySprouts\Telema\Jobs\ChooseKeyword;
use KraftySprouts\Telema\Jobs\LinkExisting;
use KraftySprouts\Telema\Jobs\SendItem;
use KraftySprouts\Telema\Jobs\SendWaiting;
use KraftySprouts\Telema\Jobs\UnlinkKeyword;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentReviewChanged;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentScheduled;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ItemBodyReader;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;
use Teme\Contracts\Plugins\HandlesActions;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsChanged;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Status\ChecksStatus;

final readonly class TelemaPlugin implements ChecksStatus, HandlesActions, HasPluginArea, HasPluginPages, Plugin, PluginHasJobs
{
    private Options $options;

    private Telema $telema;

    public function __construct(
        private ContentReader $content,
        private Jobs $jobs,
        private PublishedCounter $counter,
        private ItemBodyReader $bodies,
        OutboundHttp $http,
        SettingsReader $settings,
        SecretReader $secrets,
    ) {
        $this->options = new Options($settings, $secrets);
        $this->telema = new Telema($http, $this->options);
    }

    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentSaved::class, fn (ContentSaved $e) => $this->note($e->item));
        $hooks->on(ContentScheduled::class, fn (ContentScheduled $e) => $this->note(
            $e->item,
            scheduledFor: $e->publishAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ));
        $hooks->on(ContentTrashed::class, function (ContentTrashed $e): void {
            if (Links::isLinked($e->item->id) && Links::remember($e->item, Telema::TRASHED, false)) {
                $this->send($e->item->id);
            }
        });
        // Published again, its author may be another one, which only the job can tell.
        $hooks->on(ContentPublished::class, fn (ContentPublished $e) => $this->note($e->item, published: true));
        $hooks->on(ContentUnpublished::class, fn (ContentUnpublished $e) => $this->note($e->item));
        $hooks->on(ContentRestored::class, fn (ContentRestored $e) => $this->note($e->item));
        $hooks->on(ContentReviewChanged::class, function (ContentReviewChanged $e): void {
            // A review also closes when its article is published, which has its own hook, or trashed,
            // which moves no keyword.
            if (in_array($e->change, [ContentReviewChanged::SUBMITTED, ContentReviewChanged::RETURNED], true)) {
                $this->note($e->item);
            }
        });
        $hooks->on(ContentDeleted::class, function (ContentDeleted $e): void {
            if (Links::deleted($e->id)) {
                $this->send($e->id);
            }
        });
        $hooks->on(SettingsChanged::class, function (SettingsChanged $e): void {
            if ($e->group !== Options::GROUP) {
                return;
            }
            State::forgetConnection();
            if ($this->options->ready()) {
                Links::clearRefused();
                $this->jobs->queue('send-waiting', ['ask' => true], options: new QueueOptions(uniqueKey: 'waiting'));
            }
        });
    }

    public function jobs(): array
    {
        $sender = $this->sender();

        return [
            'send-item' => new SendItem($sender, $this->jobs),
            'send-waiting' => new SendWaiting($this->telema, $this->options, $this->jobs),
            'unlink-keyword' => new UnlinkKeyword($this->telema, $this->content),
            'choose-keyword' => new ChooseKeyword($this->telema, $sender, $this->content),
            'link-existing' => new LinkExisting($this->content, $sender, $this->options, $this->jobs),
        ];
    }

    /** The one page is the editor's Keyword pane. */
    public function pageProps(string $page, PageRequest $request): array
    {
        return $page === Pane::PAGE ? $this->pane()->props($request) : [];
    }

    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer
    {
        return $page === Pane::PAGE ? $this->pane()->act($action, $input, $request) : ActionAnswer::refused('That page doesn’t exist.');
    }

    /**
     * Another plugin says which keyword an article was written for. Its headline and its address
     * needn't say. Telema is asked by the job, so this answers at once.
     */
    public function handle(ActionRequest $request): ActionAnswer
    {
        $keyword = mb_substr(trim((string) $request->payload['keyword']), 0, 512);

        if ($keyword === '') {
            return ActionAnswer::refused('No keyword was given.');
        }
        if (! $this->options->ready()) {
            return ActionAnswer::refused('Telema isn’t connected yet.');
        }

        try {
            $item = $this->content->draft((string) $request->payload['itemId'], $request->personId)->item;
        } catch (ReadRefused $refused) {
            return ActionAnswer::refused($refused->getMessage());
        }

        $state = Words::state($item->status);

        if ($state === null || ! $this->options->covers($item->type)) {
            return ActionAnswer::refused('This kind of content isn’t linked to keywords.');
        }

        $byItself = $this->options->linksByItself();

        if (Links::told($item, $state, $keyword, $byItself) && $byItself) {
            $this->send($item->id);
        }

        return ActionAnswer::accepted();
    }

    private function pane(): Pane
    {
        return new Pane($this->telema, $this->options, $this->content, $this->jobs, $this->sender());
    }

    private function sender(): Sender
    {
        return new Sender($this->telema, $this->options, new Bylines($this->bodies));
    }

    public function pluginArea(): PluginArea
    {
        return new Area($this->telema, $this->options, $this->jobs, $this->counter);
    }

    public function statusChecks(): array
    {
        return [new ConnectionCheck($this->options)];
    }

    /** Runs inside the editor's save, so it only writes one row and queues. */
    private function note(ItemRef $item, bool $published = false, ?string $scheduledFor = null): void
    {
        $state = Words::state($item->status);

        if ($state === null || ! $this->options->covers($item->type) || ! $this->options->ready()) {
            return;
        }
        if (Links::remember($item, $state, $this->options->linksByItself(), $scheduledFor) || ($published && Links::isLinked($item->id))) {
            $this->send($item->id);
        }
    }

    private function send(string $itemId): void
    {
        $this->jobs->queue('send-item', ['itemId' => $itemId], options: new QueueOptions(uniqueKey: 'item:'.$itemId));
    }
}
