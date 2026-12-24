<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine\Type;

use App\Planning\Domain\PlannedStep;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;

class ReleaseStepsType extends JsonType
{
    public const string NAME = 'release_steps';

    /**
     * @param list<PlannedStep>|null $value
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return parent::convertToDatabaseValue(null === $value ? null : array_map($this->stored(...), $value), $platform);
    }

    /**
     * @return list<PlannedStep>|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?array
    {
        /** @var list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool, pinnedStart?: string, pinnedEnd?: string, placedFor?: string, placedHalves?: int}>|null $decoded */
        $decoded = parent::convertToPHPValue($value, $platform);

        return null === $decoded ? null : array_map(PlannedStep::fromStored(...), $decoded);
    }

    /**
     * @return array<string, mixed>
     */
    protected function stored(PlannedStep $step): array
    {
        return $step->stored();
    }
}
