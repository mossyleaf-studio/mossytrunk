<?php

declare(strict_types=1);

namespace App\Planning\Application\UnlinkMossyDew;

use App\Planning\Domain\MossyDewLinkRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UnlinkMossyDewHandler
{
    public function __construct(
        private MossyDewLinkRepository $links,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(Ulid $userId): void
    {
        $link = $this->links->ofUser($userId);
        if (null !== $link) {
            $this->links->remove($link);
            $this->transaction->saveChanges();
        }
    }
}
