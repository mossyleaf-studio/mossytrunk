<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting\Application;

use App\Accounting\Application\DeclareArtistAuthorYear\DeclareArtistAuthorYearHandler;
use App\Accounting\Application\GetArtistAuthorOverview\ArtistAuthorYearView;
use App\Accounting\Application\GetArtistAuthorOverview\GetArtistAuthorOverviewHandler;
use App\Accounting\Application\WithdrawArtistAuthorDeclaration\WithdrawArtistAuthorDeclarationHandler;
use App\Commission\Application\DeleteCommission\DeleteCommissionHandler;
use App\Commission\Application\MarkCommissionPaid\MarkCommissionPaidHandler;
use App\Commission\Application\UndoCommissionPayment\UndoCommissionPaymentHandler;
use App\Shared\Domain\BusinessTime;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCommissions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ArtistAuthorUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesCommissions;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testThereIsNoYearWithoutACommission(): void
    {
        self::assertSame([], self::getContainer()->get(GetArtistAuthorOverviewHandler::class)()->years);
    }

    public function testAPaidCommissionCountsInTheYearOfItsPaymentDayInParis(): void
    {
        $customer = self::createCustomer();
        $this->paid(self::createCommission($customer, 'Portrait', 45_000, '2024-11-02'), '2024-12-31 23:30');
        $this->paid(self::createCommission($customer, 'Fresque', 20_000, '2024-11-02'), '2025-01-01 00:00');
        self::createCommission($customer, 'Impayée', 99_000, '2024-11-02');

        $years = $this->years();

        self::assertSame([45_000, 'due', ['Portrait']], [$years[2024]->income, $years[2024]->status, array_column($years[2024]->commissions, 'title')]);
        self::assertSame([20_000, ['Fresque']], [$years[2025]->income, array_column($years[2025]->commissions, 'title')]);
        $current = (int) BusinessTime::local(new \DateTimeImmutable())->format('Y');
        self::assertSame(range($current, 2024), array_keys($years));
        self::assertSame([0, 'current', []], [$years[$current]->income, $years[$current]->status, $years[$current]->commissions]);
    }

    public function testADeclaredYearIsChangedOnceAPaymentIsUndone(): void
    {
        $commission = self::createCommission(self::createCustomer(), 'Portrait', 45_000, '2024-11-02');
        $this->paid($commission, '2024-12-01');
        $declare = self::getContainer()->get(DeclareArtistAuthorYearHandler::class);
        $states = [];
        $record = function () use (&$states): void {
            $year = $this->years()[2024];
            $states[] = [$year->status, $year->declaredIncome, $year->income];
        };

        $declare(2024);
        $record();
        self::getContainer()->get(UndoCommissionPaymentHandler::class)($commission);
        $record();
        self::getContainer()->get(DeleteCommissionHandler::class)($commission);
        $record();
        $declare(2024);
        $record();
        self::getContainer()->get(WithdrawArtistAuthorDeclarationHandler::class)(2024);

        self::assertSame([['declared', 45_000, 45_000], ['changed', 45_000, 0], ['changed', 45_000, 0], ['declared', 0, 0]], $states);
        self::assertSame([], $this->years());
    }

    private function paid(string $commission, string $moment): void
    {
        self::getContainer()->get(MarkCommissionPaidHandler::class)($commission, BusinessTime::at($moment));
    }

    /**
     * @return array<int, ArtistAuthorYearView>
     */
    private function years(): array
    {
        return array_column(self::getContainer()->get(GetArtistAuthorOverviewHandler::class)()->years, null, 'year');
    }
}
