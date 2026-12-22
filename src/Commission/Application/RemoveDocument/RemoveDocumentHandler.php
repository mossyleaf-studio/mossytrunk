<?php

declare(strict_types=1);

namespace App\Commission\Application\RemoveDocument;

use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class RemoveDocumentHandler
{
    public function __construct(
        private CommissionDocumentRepository $documents,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId, DocumentKind $kind): void
    {
        $this->documents->remove($this->documents->get(Ulid::fromString($commissionId), $kind));
        $this->transaction->saveChanges();
    }
}
