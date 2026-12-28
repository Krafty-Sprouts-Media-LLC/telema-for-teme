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

use KraftySprouts\Telema\Jobs\ChooseKeyword;
use KraftySprouts\Telema\Jobs\LinkExisting;
use KraftySprouts\Telema\Jobs\LinkKeyword;
use KraftySprouts\Telema\Jobs\SendItem;
use KraftySprouts\Telema\Jobs\SendWaiting;
use KraftySprouts\Telema\Jobs\UnlinkKeyword;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Content\ContentDeleted;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentRestored;
use Teme\Contracts\Content\ContentReviewChanged;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentScheduled;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\PublishedCounter;
use Teme\Contracts\Editor\HasEditorPanels;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Jobs\Jobs;
use Teme\Contracts\Jobs\PluginHasJobs;
use Teme\Contracts\Jobs\QueueOptions;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsChanged;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\Status\ChecksStatus;

final readonly class TelemaPlugin implements ChecksStatus, HasEditorPanels, HasPluginArea, Plugin, PluginHasJobs
{
    private Options $options;

    private Telema $telema;

    public function __construct(
        private ContentReader $content,
        private Jobs $jobs,
        private PublishedCounter $counter,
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
        $hooks->on(ContentScheduled::class, fn (ContentScheduled $e) => $this->note($e->item));
        $hooks->on(ContentPublished::class, fn (ContentPublished $e) => $this->note($e->item));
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
        $sender = new Sender($this->telema, $this->options);

        return [
            'send-item' => new SendItem($sender, $this->jobs),
            'send-waiting' => new SendWaiting($this->telema, $this->options, $this->jobs),
            'link-keyword' => new LinkKeyword($this->telema, $sender, $this->content),
            'unlink-keyword' => new UnlinkKeyword($this->telema, $this->content),
            'choose-keyword' => new ChooseKeyword($this->telema, $sender, $this->content),
            'link-existing' => new LinkExisting($this->content, $sender, $this->options, $this->jobs),
        ];
    }

    public function editorPanels(): array
    {
        return ['keyword' => new Panel($this->options)];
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
    private function note(ItemRef $item): void
    {
        $state = Words::state($item->status);

        if ($state === null || ! $this->options->covers($item->type) || ! $this->options->ready()) {
            return;
        }
        if (Links::remember($item, $state, $this->options->linksByItself())) {
            $this->send($item->id);
        }
    }

    private function send(string $itemId): void
    {
        $this->jobs->queue('send-item', ['itemId' => $itemId], options: new QueueOptions(uniqueKey: 'item:'.$itemId));
    }
}
