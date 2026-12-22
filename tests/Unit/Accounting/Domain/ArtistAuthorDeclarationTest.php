<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting\Domain;

use App\Accounting\Domain\ArtistAuthorDeclaration;
use App\Accounting\Domain\DeclarationStatus;
use App\Accounting\Domain\Exception\DeclarationYearNotOver;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ArtistAuthorDeclarationTest extends TestCase
{
    public function testAYearIsDeclaredOnlyOnceItIsOverInParis(): void
    {
        self::assertSame(2025, self::declare('2025-12-31 23:30 UTC')->year());

        $this->expectException(DeclarationYearNotOver::class);

        self::declare('2025-12-31 23:59 Europe/Paris');
    }

    public function testAYearIsInProgressThenToDeclareThenDeclaredOrChanged(): void
    {
        $declaration = self::declare('2026-05-02 10:00 Europe/Paris');

        self::assertSame(DeclarationStatus::Current, self::statusOf('2025-12-31 23:00'));
        self::assertSame(DeclarationStatus::Due, self::statusOf('2026-01-01 00:00'));
        self::assertSame(DeclarationStatus::Due, self::statusOf('2027-08-01 10:00'));
        self::assertSame(DeclarationStatus::Declared, self::statusOf('2026-06-01 10:00', 45_000, $declaration));
        self::assertSame(DeclarationStatus::Changed, self::statusOf('2026-06-01 10:00', 0, $declaration));
    }

    private static function declare(string $moment): ArtistAuthorDeclaration
    {
        return ArtistAuthorDeclaration::record(TestWorkspace::get(), 2025, Money::cents(45_000), new \DateTimeImmutable($moment));
    }

    private static function statusOf(string $today, int $income = 45_000, ?ArtistAuthorDeclaration $declaration = null): DeclarationStatus
    {
        return DeclarationStatus::ofYear(2025, Money::cents($income), $declaration, BusinessTime::at($today));
    }
}
