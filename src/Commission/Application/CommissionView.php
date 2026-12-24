<?php

declare(strict_types=1);

namespace App\Commission\Application;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionLine;
use App\Commission\Domain\DocumentKind;

final readonly class CommissionView
{
    /**
     * @param array{id: string, name: string}                                                            $customer
     * @param list<array{name: string, details: string|null, quantity: int, unitPrice: int, total: int}> $lines
     * @param list<DocumentKind>                                                                         $documents
     * @param list<array{number: int|null, issuedOn: string|null, replaces: int|null}>                   $invoices
     * @param array{number: int, issuedOn: string}|null                                                  $quote
     */
    public function __construct(
        public string $id,
        public array $customer,
        public string $title,
        public string $date,
        public ?string $note,
        public ?string $paidOn,
        public array $lines,
        public int $total,
        public array $documents,
        public array $invoices,
        public ?array $quote,
    ) {
    }

    /**
     * @param list<DocumentKind>       $documents
     * @param list<CommissionDocument> $invoices
     */
    public static function of(Commission $commission, array $documents, array $invoices, ?CommissionDocument $quote): self
    {
        $customer = $commission->customer();
        $number = $quote?->number();
        $issuedOn = $quote?->issuedOn();

        return new self(
            (string) $commission->id(),
            ['id' => (string) $customer->id(), 'name' => $customer->name()],
            $commission->title(),
            $commission->date()->format('Y-m-d'),
            $commission->note(),
            $commission->paidOn()?->format('Y-m-d'),
            array_map(static fn (CommissionLine $line): array => [
                'name' => $line->name(),
                'details' => $line->details(),
                'quantity' => $line->quantity(),
                'unitPrice' => $line->unitPrice()->amount(),
                'total' => $line->total()->amount(),
            ], $commission->lines()),
            $commission->total()->amount(),
            $documents,
            array_map(static fn (CommissionDocument $invoice): array => [
                'number' => $invoice->number(),
                'issuedOn' => $invoice->issuedOn()?->format('Y-m-d'),
                'replaces' => $invoice->replacesNumber(),
            ], $invoices),
            null === $number || null === $issuedOn ? null : ['number' => $number, 'issuedOn' => $issuedOn->format('Y-m-d')],
        );
    }
}
