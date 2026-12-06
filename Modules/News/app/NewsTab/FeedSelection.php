<?php

namespace Modules\News\NewsTab;

/**
 * Which posts of which feeds a section takes: up to `limit` posts its layout can draw, newest
 * first, or in the feed's own order first when `manualOrder` is set and there is one feed.
 */
final readonly class FeedSelection
{
    /**
     * @param  list<int>  $feedIds
     */
    public function __construct(
        public array $feedIds,
        public NewsSectionLayout $layout,
        public int $limit,
        public bool $manualOrder = false,
    ) {}

    public function usesManualOrder(): bool
    {
        return $this->manualOrder && count($this->feedIds) === 1;
    }
}
