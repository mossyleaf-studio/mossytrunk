<?php

declare(strict_types=1);

namespace App\Accounting\Application\GetArtistAuthorOverview;

use App\Accounting\Application\CommissionReceipt;
use App\Accounting\Application\YearReceipts;
use App\Accounting\Domain\ArtistAuthorDeclaration;
use App\Accounting\Domain\DeclarationStatus;
use App\Shared\Domain\ContributionRates;

final readonly class ArtistAuthorYearView
{
    /**
     * @param list<CommissionReceipt> $commissions
     */
    public function __construct(
        public int $year,
        public int $income,
        public float $rate,
        public int $contribution,
        public string $status,
        public ?int $declaredIncome,
        public ?string $declaredAt,
        public array $commissions,
    ) {
    }

    public static function of(YearReceipts $receipts, ContributionRates $rates, ?ArtistAuthorDeclaration $declaration, \DateTimeImmutable $today): self
    {
        return new self(
            $receipts->year,
            $receipts->income->amount(),
            $rates->commissionsPercent(),
            $rates->onCommissions($receipts->income)->amount(),
            DeclarationStatus::ofYear($receipts->year, $receipts->income, $declaration, $today)->value,
            $declaration?->income()->amount(),
            $declaration?->declaredAt()->format(\DateTimeInterface::ATOM),
            $receipts->commissions,
        );
    }
}
