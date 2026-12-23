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
use Symfony\Component\Uid\Ulid;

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
        if ([] !== $this->links->syncing()) {
            $this->lock->run($this->syncEveryone(...));
        }
    }

    private function syncEveryone(): void
    {
        $this->loaded->forget();
        $ids = array_map(static fn (MossyDewLink $link): Ulid => $link->id(), $this->links->syncing());
        $pulled = array_filter($ids, fn (Ulid $id): bool => ($this->attempt)($id, $this->pull));
        foreach ($pulled as $id) {
            ($this->attempt)($id, function (MossyDewLink $link): void {
                ($this->push)($link);
                $this->attempt->succeeded($link);
            });
        }
    }
}
