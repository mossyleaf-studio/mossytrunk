<?php

declare(strict_types=1);

namespace App\Commission\Application\GenerateDocument;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\Exception\IssueDayAfterNextInvoice;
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
        if (DocumentKind::Quote === $kind) {
            $number = $this->documents->find($commission->id(), $kind)?->number();

            return new IssuedNumber($number ?? $settings->takeNumber($kind, $this->documents->highestQuoteNumber()), $this->dayFrom(null, $day));
        }

        $replaces = $this->replacedBy($commission);

        return new IssuedNumber($settings->takeNumber($kind), $this->dayFrom($this->documents->lastInvoiceDay(), $day), $replaces);
    }

    public function reissue(CommissionDocument $invoice, ?\DateTimeImmutable $day): IssuedNumber
    {
        $number = $invoice->number();
        $issuedOn = $invoice->issuedOn();
        \assert(null !== $number && null !== $issuedOn);
        $day = $this->dayFrom($this->documents->lastInvoiceDay($number), $day ?? BusinessTime::midnightOfDate($issuedOn));
        $next = $this->documents->nextInvoiceDay($number);
        if (null !== $next && $day > $next) {
            throw new IssueDayAfterNextInvoice($next);
        }

        return new IssuedNumber($number, $day, $invoice->replacesNumber());
    }

    private function dayFrom(?\DateTimeImmutable $last, ?\DateTimeImmutable $chosen): \DateTimeImmutable
    {
        $today = BusinessTime::midnightOf($this->clock->now());
        $day = $chosen ?? $today;
        if ($day > $today) {
            throw new IssueDayInTheFuture();
        }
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
