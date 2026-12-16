<?php

declare(strict_types=1);

namespace App\Domain\Discount;

use Symfony\Component\Uid\Ulid;

final readonly class TargetNames
{
    /**
     * @param array<string, string> $names
     */
    public function __construct(private array $names)
    {
    }

    public function of(Ulid $id): string
    {
        return $this->names[(string) $id] ?? throw new \OutOfBoundsException(\sprintf('No name for target %s.', $id));
    }

    public static function label(string $name, ?string $collectionName, ?string $variant): string
    {
        return implode(' · ', array_filter([$name, $collectionName, $variant], static fn (?string $part): bool => null !== $part));
    }
}
