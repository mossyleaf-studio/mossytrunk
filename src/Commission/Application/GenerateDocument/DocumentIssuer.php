<?php

declare(strict_types=1);

namespace App\Commission\Application\GenerateDocument;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\Exception\IssueDayBeforeLastInvoice;
use App\Commission\Domain\Exception\IssueDayInTheFuture;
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

    public function issue(Commission $commission, DocumentKind $kind, DocumentSettings $settings, ?\DateTimeImmutable $day = null): IssuedNumber
    {
        $replaces = DocumentKind::Invoice === $kind ? $this->replacedBy($commission) : null;

        return new IssuedNumber($settings->takeNumber($kind), $this->dayOf($kind, $day), $replaces);
    }

    private function dayOf(DocumentKind $kind, ?\DateTimeImmutable $chosen): \DateTimeImmutable
    {
        $today = BusinessTime::midnightOf($this->clock->now());
        $day = $chosen ?? $today;
        if ($day > $today) {
            throw new IssueDayInTheFuture();
        }
        $last = DocumentKind::Invoice === $kind ? $this->documents->lastInvoiceDay() : null;
        if (null !== $last && $day < $last) {
            throw new IssueDayBeforeLastInvoice($last);
        }

        return $day;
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
