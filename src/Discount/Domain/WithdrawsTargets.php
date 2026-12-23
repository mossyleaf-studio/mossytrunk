<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Discount\Domain\Exception\OnlyEligibleCategory;
use App\Discount\Domain\Exception\OnlyEligibleCollection;
use App\Discount\Domain\Exception\OnlyEligibleFormat;
use App\Discount\Domain\Exception\OnlyEligibleProduct;
use Symfony\Component\Uid\Ulid;

trait WithdrawsTargets
{
    public function withdrawProduct(Ulid $productId, string $productName): void
    {
        if ($this->upkeep()->onlyTargets(TargetKind::Product, $productId)) {
            throw new OnlyEligibleProduct($this->name, $productName);
        }
        $this->upkeep()->withdraw(TargetKind::Product, $productId);
    }

    public function withdrawCategory(Ulid $categoryId, string $categoryName): void
    {
        if ($this->upkeep()->onlyTargets(TargetKind::Category, $categoryId)) {
            throw new OnlyEligibleCategory($this->name, $categoryName);
        }
        $this->upkeep()->withdraw(TargetKind::Category, $categoryId);
    }

    public function withdrawCollection(Ulid $collectionId, string $collectionName): void
    {
        if ($this->upkeep()->onlyTargetsCollection($collectionId)) {
            throw new OnlyEligibleCollection($this->name, $collectionName);
        }
        $this->upkeep()->withdrawCollection($collectionId);
    }

    public function withdrawFormat(Ulid $formatId, string $formatName): void
    {
        if ($this->upkeep()->onlyTargets(TargetKind::Format, $formatId)) {
            throw new OnlyEligibleFormat($this->name, $formatName);
        }
        $this->upkeep()->withdraw(TargetKind::Format, $formatId);
    }

    public function filtersByFormat(): bool
    {
        return $this->upkeep()->filtersByFormat();
    }

    public function filtersByCollection(): bool
    {
        return $this->upkeep()->filtersByCollection();
    }
}
