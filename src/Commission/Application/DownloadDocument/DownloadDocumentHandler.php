<?php

declare(strict_types=1);

namespace App\Commission\Application\DownloadDocument;

use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use Symfony\Component\Uid\Ulid;

final readonly class DownloadDocumentHandler
{
    public function __construct(private CommissionDocumentRepository $documents)
    {
    }

    public function __invoke(string $commissionId, DocumentKind $kind): DocumentFile
    {
        $document = $this->documents->get(Ulid::fromString($commissionId), $kind);

        return new DocumentFile($document->commission()->title(), $document->content());
    }
}
