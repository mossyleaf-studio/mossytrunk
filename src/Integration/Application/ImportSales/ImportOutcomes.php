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
     */
    public function __construct(private array $sales, private array $outcomes)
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
        $waiting = [...array_keys($this->outcomes, SaleOutcome::WithoutEvent, true), ...array_keys($this->outcomes, SaleOutcome::WaitingForItems, true)];

        return [] === $waiting ? null : min(array_map(fn (int|string $id): \DateTimeImmutable => $this->sales[$id]->placedAt, $waiting));
    }

    public function report(FetchedSales $fetched, CatalogueGrowth $growth, ExternalItemResolver $resolver): ImportReport
    {
        return new ImportReport(
            $fetched->description->key,
            $fetched->description->label,
            $this->count(SaleOutcome::Imported),
            $fetched->alreadyImported,
            $growth->createdCount(),
            $growth->typesCreatedCount(),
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
        );
    }
}
