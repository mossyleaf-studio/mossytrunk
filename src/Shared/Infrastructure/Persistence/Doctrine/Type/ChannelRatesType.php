<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\ChannelRate;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonbType;

final class ChannelRatesType extends JsonbType
{
    public const string NAME = 'channel_rates';

    /**
     * @param list<ChannelRate>|null $value
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return parent::convertToDatabaseValue(null === $value ? null : array_map(static fn (ChannelRate $rate): array => $rate->stored(), $value), $platform);
    }

    /**
     * @return list<ChannelRate>|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        /** @var list<array{label: string, kind: string, amount: int}>|null $decoded */
        $decoded = parent::convertToPHPValue($value, $platform);

        return null === $decoded ? null : array_map(ChannelRate::fromArray(...), $decoded);
    }
}
