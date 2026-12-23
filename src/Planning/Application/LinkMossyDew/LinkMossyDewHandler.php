<?php

declare(strict_types=1);

namespace App\Planning\Application\LinkMossyDew;

use App\Planning\Application\MossyDew\TokenVault;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Symfony\Component\Uid\Ulid;

final readonly class LinkMossyDewHandler
{
    public function __construct(
        private MossyDewLinkRepository $links,
        private TokenVault $vault,
        private WorkspaceContext $workspaces,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(Ulid $userId, string $token): void
    {
        $previous = $this->links->ofUser($userId);
        if (null !== $previous) {
            $this->links->remove($previous);
            $this->transaction->saveChanges();
        }

        $workspace = $this->workspaces->current();
        $this->links->add(MossyDewLink::of($workspace, $userId, $this->vault->seal(trim($token), $workspace, $userId)));
        $this->transaction->saveChanges();
    }
}
