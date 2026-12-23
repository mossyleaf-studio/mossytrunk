<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Application\MossyDew\Exception\MossyDewLinkGone;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\WorkspaceContext;

final readonly class SyncRecord
{
    public function __construct(
        private AtomicChange $atomic,
        private WorkspaceContext $workspaces,
        private MossyDewLinkRepository $links,
    ) {
    }

    /**
     * @param callable(): void $change
     */
    public function save(callable $change): void
    {
        $this->atomic->apply($change, $this->workspaces->current()->id());
    }

    /**
     * @param callable(): void $change
     */
    public function saveFor(MossyDewLink $link, callable $change): void
    {
        $kept = $this->atomic->apply(function () use ($link, $change): bool {
            if (null === $this->links->find($link->id())) {
                return false;
            }
            $change();

            return true;
        }, $this->workspaces->current()->id());

        if (!$kept) {
            throw new MossyDewLinkGone();
        }
    }
}
