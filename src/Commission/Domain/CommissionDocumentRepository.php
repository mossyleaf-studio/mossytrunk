<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use Symfony\Component\Uid\Ulid;

interface CommissionDocumentRepository
{
    public function add(CommissionDocument $document): void;

    public function find(Ulid $commissionId, DocumentKind $kind): ?CommissionDocument;

    public function get(Ulid $commissionId, DocumentKind $kind): CommissionDocument;

    /**
     * @return list<DocumentKind>
     */
    public function kindsOf(Ulid $commissionId): array;

    /**
     * @return list<CommissionDocument>
     */
    public function issuedInvoices(Ulid $commissionId): array;

    public function highestQuoteNumber(): ?int;

    public function lastInvoiceDay(?int $before = null): ?\DateTimeImmutable;

    public function nextInvoiceDay(int $after): ?\DateTimeImmutable;

    public function remove(CommissionDocument $document): void;
}
