<?php

declare(strict_types=1);

namespace App\Commission\Application;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionLine;
use App\Commission\Domain\DocumentKind;

final readonly class CommissionView
{
    /**
     * @param array{id: string, name: string}                                      $customer
     * @param list<array{name: string, quantity: int, unitPrice: int, total: int}> $lines
     * @param list<DocumentKind>                                                   $documents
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
    ) {
    }

    /**
     * @param list<DocumentKind> $documents
     */
    public static function of(Commission $commission, array $documents): self
    {
        $customer = $commission->customer();

        return new self(
            (string) $commission->id(),
            ['id' => (string) $customer->id(), 'name' => $customer->name()],
            $commission->title(),
            $commission->date()->format('Y-m-d'),
            $commission->note(),
            $commission->paidOn()?->format('Y-m-d'),
            array_map(static fn (CommissionLine $line): array => [
                'name' => $line->name(),
                'quantity' => $line->quantity(),
                'unitPrice' => $line->unitPrice()->amount(),
                'total' => $line->total()->amount(),
            ], $commission->lines()),
            $commission->total()->amount(),
            $documents,
        );
    }
}
