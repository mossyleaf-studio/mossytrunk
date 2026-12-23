<?php

declare(strict_types=1);

namespace App\Planning\Application\ChooseMossyDewProject;

use App\Planning\Domain\MossyDewLinkRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\Uid\Ulid;

final readonly class ChooseMossyDewProjectHandler
{
    public function __construct(
        private MossyDewLinkRepository $links,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(Ulid $userId, string $projectId): void
    {
        $link = $this->links->ofUser($userId) ?? throw new NotFound('mossydew_link', (string) $userId);
        $link->chooseProject($projectId);
        $this->transaction->saveChanges();
    }
}
