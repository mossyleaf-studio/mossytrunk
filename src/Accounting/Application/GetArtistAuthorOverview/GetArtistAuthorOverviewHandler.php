<?php

declare(strict_types=1);

namespace App\Accounting\Application\GetArtistAuthorOverview;

use App\Accounting\Application\CommissionReceipt;
use App\Accounting\Application\CommissionReceipts;
use App\Accounting\Application\YearReceipts;
use App\Accounting\Domain\ArtistAuthorDeclarationRepository;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\DateRange;
use Psr\Clock\ClockInterface;

final readonly class GetArtistAuthorOverviewHandler
{
    public function __construct(
        private CommissionReceipts $commissions,
        private ArtistAuthorDeclarationRepository $declarations,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(): ArtistAuthorOverview
    {
        $receipts = $this->commissions->ofWorkspace();
        $declarations = $this->declarations->byYear();
        $years = [...array_map(static fn (CommissionReceipt $receipt): int => $receipt->firstYear(), $receipts), ...array_keys($declarations)];
        if ([] === $years) {
            return new ArtistAuthorOverview([]);
        }
        $today = $this->clock->now();
        $rates = $this->workspace->current()->contributionRates();
        $current = DateRange::yearOf($today);

        return new ArtistAuthorOverview(array_map(
            static fn (int $year): ArtistAuthorYearView => ArtistAuthorYearView::of(YearReceipts::of($year, $receipts), $rates->of($year), $declarations[$year] ?? null, $today),
            range($current, min($current, ...$years)),
        ));
    }
}
