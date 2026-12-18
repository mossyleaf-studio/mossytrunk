<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Identity\Domain\Workspace;
use App\Stock\Domain\Exception\NegativeLowStockThreshold;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'product_stock_setting')]
#[ORM\UniqueConstraint(name: 'product_stock_setting_product', columns: ['product_id'])]
class ProductStockSetting
{
    public const int DEFAULT_LOW_STOCK_THRESHOLD = 10;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $productId;

    #[ORM\Column]
    private int $lowStockThreshold;

    private function __construct(Workspace $workspace, Ulid $productId, int $lowStockThreshold)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->productId = $productId;
        $this->alertBelow($lowStockThreshold);
    }

    public static function for(Workspace $workspace, Ulid $productId, int $lowStockThreshold): self
    {
        return new self($workspace, $productId, $lowStockThreshold);
    }

    public function alertBelow(int $threshold): void
    {
        if ($threshold < 0) {
            throw new NegativeLowStockThreshold();
        }

        $this->lowStockThreshold = $threshold;
    }

    public function productId(): Ulid
    {
        return $this->productId;
    }

    public function lowStockThreshold(): int
    {
        return $this->lowStockThreshold;
    }
}
