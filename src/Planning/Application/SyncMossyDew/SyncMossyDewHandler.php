<?php

declare(strict_types=1);

namespace App\Planning\Application\SyncMossyDew;

use App\Planning\Application\MossyDew\SyncAttempt;
use App\Planning\Application\MossyDew\SyncLock;
use App\Planning\Application\MossyDew\TaskPull;
use App\Planning\Application\MossyDew\TaskPush;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Shared\Application\LoadedAggregates;

final readonly class SyncMossyDewHandler
{
    public function __construct(
        private MossyDewLinkRepository $links,
        private SyncLock $lock,
        private LoadedAggregates $loaded,
        private TaskPull $pull,
        private TaskPush $push,
        private SyncAttempt $attempt,
    ) {
    }

    public function __invoke(): void
    {
        if ([] === $this->links->syncing() || !$this->lock->acquire()) {
            return;
        }

        try {
            $this->loaded->forget();
            $pulled = array_filter($this->links->syncing(), fn (MossyDewLink $link): bool => ($this->attempt)($link, $this->pull));
            foreach ($pulled as $link) {
                if (($this->attempt)($link, $this->push)) {
                    $this->attempt->succeeded($link);
                }
            }
        } finally {
            $this->lock->release();
        }
    }
}
