<?php

declare(strict_types=1);

namespace App\Commission\Application\DownloadInvoice;

use App\Commission\Application\DownloadDocument\DocumentFile;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\Uid\Ulid;

final readonly class DownloadInvoiceHandler
{
    public function __construct(private CommissionDocumentRepository $documents)
    {
    }

    public function __invoke(string $commissionId, int $number): DocumentFile
    {
        foreach ($this->documents->issuedInvoices(Ulid::fromString($commissionId)) as $invoice) {
            if ($invoice->number() === $number) {
                return new DocumentFile($invoice->commission()->title(), $invoice->content());
            }
        }

        throw new NotFound('commission_document', $commissionId);
    }
}
