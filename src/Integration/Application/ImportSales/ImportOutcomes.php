<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Shared\Domain\BusinessTime;

final readonly class ImportOutcomes
{
    /**
     * @param array<array-key, ExternalSale> $sales
     * @param array<array-key, SaleOutcome>  $outcomes
     * @param list<RefusedSale>              $refused
     */
    public function __construct(private array $sales, private array $outcomes, private array $refused = [])
    {
    }

    public function count(SaleOutcome $outcome): int
    {
        return \count(array_keys($this->outcomes, $outcome, true));
    }

    /**
     * @return list<string>
     */
    public function datesWithoutEvent(): array
    {
        $dates = [];
        foreach (array_keys($this->outcomes, SaleOutcome::WithoutEvent, true) as $id) {
            $dates[BusinessTime::day($this->sales[$id]->placedAt)] = true;
        }
        $dates = array_map(strval(...), array_keys($dates));
        sort($dates);

        return $dates;
    }

    public function oldestWaiting(): ?\DateTimeImmutable
    {
        $dates = [
            ...array_map(static fn (ExternalSale $sale): \DateTimeImmutable => $sale->placedAt, $this->waiting()),
            ...array_map(static fn (RefusedSale $sale): \DateTimeImmutable => $sale->placedAt, $this->refused),
        ];

        return [] === $dates ? null : min($dates);
    }

    public function report(FetchedSales $fetched, CatalogueGrowth $growth, ExternalItemResolver $resolver): ImportReport
    {
        return new ImportReport(
            $fetched->description->key,
            $fetched->description->label,
            $this->count(SaleOutcome::Imported),
            $fetched->alreadyImported,
            $growth->createdCount(),
            $growth->categoriesCreatedCount(),
            $this->count(SaleOutcome::WithoutEvent),
            $this->datesWithoutEvent(),
            $this->count(SaleOutcome::WaitingForItems),
            $resolver->memory->itemsToLink(),
            $this->count(SaleOutcome::WithoutItems),
            $resolver->memory->linksDropped(),
            $fetched->feesUpdated,
            $fetched->cancelled,
            $fetched->unreadable,
            $fetched->unreadableReferences,
            $this->leftOut($fetched),
            $this->refused,
        );
    }

    /**
     * @return list<string>
     */
    private function leftOut(FetchedSales $fetched): array
    {
        $live = array_filter($this->waiting(), static fn (ExternalSale $sale): bool => null === $sale->cancelledAt);

        return [...array_values(array_map(static fn (ExternalSale $sale): string => $sale->reference, $live)), ...$fetched->unreadableNotImported];
    }

    /**
     * @return list<ExternalSale>
     */
    private function waiting(): array
    {
        $ids = [...array_keys($this->outcomes, SaleOutcome::WithoutEvent, true), ...array_keys($this->outcomes, SaleOutcome::WaitingForItems, true), ...array_keys($this->outcomes, SaleOutcome::Refused, true)];

        return array_map(fn (int|string $id): ExternalSale => $this->sales[$id], $ids);
    }
}
