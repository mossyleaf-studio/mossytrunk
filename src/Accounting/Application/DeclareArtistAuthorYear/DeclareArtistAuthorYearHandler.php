<?php

declare(strict_types=1);

namespace App\Accounting\Application\DeclareArtistAuthorYear;

use App\Accounting\Application\CommissionReceipts;
use App\Accounting\Application\YearReceipts;
use App\Accounting\Domain\ArtistAuthorDeclaration;
use App\Accounting\Domain\ArtistAuthorDeclarationRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Psr\Clock\ClockInterface;

final readonly class DeclareArtistAuthorYearHandler
{
    public function __construct(
        private CommissionReceipts $commissions,
        private ArtistAuthorDeclarationRepository $declarations,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(int $year): void
    {
        $income = YearReceipts::of($year, $this->commissions->ofWorkspace())->income;
        $previous = $this->declarations->find($year);
        if (null === $previous) {
            $this->declarations->add(ArtistAuthorDeclaration::record($this->workspace->current(), $year, $income, $this->clock->now()));
        } else {
            $previous->declare($income, $this->clock->now());
        }
        $this->transaction->saveChanges();
    }
}
