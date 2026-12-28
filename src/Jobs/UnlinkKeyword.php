<?php

/**
 * Unlink, in the editor's panel and in the Articles table.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Jobs;

use KraftySprouts\Telema\Links;
use KraftySprouts\Telema\Telema;
use KraftySprouts\Telema\TelemaAway;
use KraftySprouts\Telema\TelemaRefused;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Jobs\JobContext;
use Teme\Contracts\Jobs\JobFailed;
use Teme\Contracts\Jobs\JobHandler;

final readonly class UnlinkKeyword implements JobHandler
{
    public function __construct(private Telema $telema, private ContentReader $content) {}

    public function handle(JobContext $context): void
    {
        // Reading the draft is what checks that this person may change the article.
        $payload = $context->payload();
        $itemId = $this->content->draft((string) ($payload['itemId'] ?? $payload['record'] ?? ''), $context->personId())->item->id;

        try {
            $this->telema->unlink($itemId);
        } catch (TelemaAway|TelemaRefused $problem) {
            throw JobFailed::permanently($problem->getMessage());
        }

        Links::unlinked($itemId);
        $context->summary('Unlinked.');
    }
}
