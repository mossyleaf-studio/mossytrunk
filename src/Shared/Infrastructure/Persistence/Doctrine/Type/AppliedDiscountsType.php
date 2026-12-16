<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\AppliedDiscount;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;

final class AppliedDiscountsType extends JsonbType
{
    public const string NAME = 'applied_discounts';

    /**
     * @param list<AppliedDiscount>|null $value
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return parent::convertToDatabaseValue(null === $value ? null : array_map(static fn (AppliedDiscount $discount): array => $discount->stored(), $value), $platform);
    }

    /**
     * @return list<AppliedDiscount>|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        /** @var list<array{label: string, amount: int, ruleId?: ?string, manual?: array{kind: string, value: int}, covers?: list<array{productId: string, variant: ?string, quantity: int}>}>|null $decoded */
        $decoded = parent::convertToPHPValue($value, $platform);

        return null === $decoded ? null : array_map(AppliedDiscount::fromArray(...), $decoded);
    }
}
