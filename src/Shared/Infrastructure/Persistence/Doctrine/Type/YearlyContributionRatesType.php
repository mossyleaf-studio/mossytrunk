<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\ContributionRates;
use App\Shared\Domain\YearlyContributionRates;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;

final class YearlyContributionRatesType extends JsonbType
{
    public const string NAME = 'yearly_contribution_rates';

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (!$value instanceof YearlyContributionRates) {
            return null;
        }

        return parent::convertToDatabaseValue(array_map(static function (int $year) use ($value): array {
            $rates = $value->of($year);

            return ['year' => $year, 'sales' => $rates->sales, 'commissions' => $rates->commissions];
        }, $value->years()), $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): YearlyContributionRates
    {
        /** @var list<array{year: int, sales: int, commissions: int}>|null $stored */
        $stored = parent::convertToPHPValue($value, $platform);

        return array_reduce($stored ?? [], static fn (YearlyContributionRates $rates, array $row): YearlyContributionRates => $rates->with($row['year'], ContributionRates::of($row['sales'], $row['commissions'])), YearlyContributionRates::none());
    }
}
