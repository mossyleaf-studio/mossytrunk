<?php

declare(strict_types=1);

namespace App\Commission\Application\GenerateDocument;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\Exception\PaidInvoiceNotReplaceable;
use App\Commission\Domain\IssuedNumber;
use App\Shared\Domain\BusinessTime;
use Psr\Clock\ClockInterface;

final readonly class DocumentIssuer
{
    public function __construct(
        private CommissionDocumentRepository $documents,
        private ClockInterface $clock,
    ) {
    }

    public function issue(Commission $commission, DocumentKind $kind, DocumentSettings $settings): IssuedNumber
    {
        $replaces = DocumentKind::Invoice === $kind ? $this->replacedBy($commission) : null;

        return new IssuedNumber($settings->takeNumber($kind), new \DateTimeImmutable(BusinessTime::day($this->clock->now())), $replaces);
    }

    private function replacedBy(Commission $commission): ?int
    {
        $issued = $this->documents->issuedInvoices($commission->id());
        if ([] === $issued) {
            return null;
        }
        if ($commission->isPaid()) {
            throw new PaidInvoiceNotReplaceable();
        }

        return end($issued)->number();
    }
}
