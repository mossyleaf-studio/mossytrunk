<?php

declare(strict_types=1);

namespace App\Commission\Application\AttachDocument;

use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\DocumentKind;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class AttachDocumentHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private CommissionDocumentRepository $documents,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId, DocumentKind $kind, string $content): void
    {
        $commission = $this->commissions->get(Ulid::fromString($commissionId));
        $document = $this->documents->find($commission->id(), $kind);
        if (null === $document) {
            $this->documents->add(CommissionDocument::attach($commission, $kind, $content));
        } else {
            $document->replace($content);
        }
        $this->transaction->saveChanges();
    }
}
