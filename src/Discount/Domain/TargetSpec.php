<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use Symfony\Component\Uid\Ulid;

final readonly class TargetSpec
{
    private function __construct(
        public TargetKind $kind,
        public Ulid $id,
        public ?string $variant,
        public ?Ulid $collectionId,
        private string $name,
        private ?string $collectionName,
    ) {
    }

    public static function product(Ulid $id, string $name, ?string $variant = null): self
    {
        return new self(TargetKind::Product, $id, $variant, null, $name, null);
    }

    public static function category(Ulid $id, string $name, ?string $variant = null, ?Ulid $collectionId = null, ?string $collectionName = null): self
    {
        return new self(TargetKind::Category, $id, $variant, $collectionId, $name, $collectionName);
    }

    public static function format(Ulid $id, string $name, ?Ulid $collectionId = null, ?string $collectionName = null): self
    {
        return new self(TargetKind::Format, $id, null, $collectionId, $name, $collectionName);
    }

    public function label(): string
    {
        return TargetNames::label($this->name, $this->collectionName, $this->variant);
    }
}
