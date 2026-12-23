<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\AdaptationsPending;
use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\RenditionAlreadyProduced;
use App\Design\Domain\Exception\UnknownAdaptation;
use App\Product\Domain\ProductVariants;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'design_rendition')]
#[ORM\Index(name: 'design_rendition_product_idx', columns: ['product_id'])]
class Rendition
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Design::class, inversedBy: 'renditions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Design $design;

    #[ORM\ManyToOne(targetEntity: Format::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Format $format;

    #[ORM\Column(length: 255)]
    private string $productName;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'selling_price_')]
    private Money $sellingPrice;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $variants = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $adaptations = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $doneAdaptations = [];

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $productId = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(Design $design, Format $format, \DateTimeImmutable $now)
    {
        $this->id = new Ulid();
        $this->design = $design;
        $this->format = $format;
        $this->createdAt = $now;
        $this->adaptations = $format->adaptations();
        $this->adjust($design->name(), $format->sellingPrice(), $format->variants());
    }

    /**
     * @param list<string> $variants
     */
    public function adopt(Ulid $productId, string $productName, Money $sellingPrice, array $variants): void
    {
        $this->adjust($productName, $sellingPrice, $variants);
        $this->doneAdaptations = $this->adaptations;
        $this->productId = $productId;
    }

    public function isProduced(): bool
    {
        return null !== $this->productId;
    }

    public function assertAdapted(): void
    {
        $count = \count($this->pendingAdaptations());
        if ($count > 0) {
            throw new AdaptationsPending($this->displayName(), $count);
        }
    }

    private function assertEditable(): void
    {
        if ($this->isProduced()) {
            throw new RenditionAlreadyProduced($this->displayName());
        }
    }

    /**
     * @param list<string> $variants
     */
    public function adjust(string $productName, Money $sellingPrice, array $variants): void
    {
        $this->assertEditable();
        $productName = trim($productName);
        if ('' === $productName) {
            throw new EmptyDesignName('product');
        }
        if ($sellingPrice->isNegative()) {
            throw new NegativeAmount('price');
        }

        $this->productName = $productName;
        $this->sellingPrice = $sellingPrice;
        $this->variants = $this->variantSet()->replacedBy($variants)->labels();
    }

    public function tick(string $adaptation, bool $done): void
    {
        $this->assertEditable();
        if (!\in_array($adaptation, $this->adaptations, true)) {
            throw new UnknownAdaptation($adaptation);
        }

        $remaining = array_values(array_filter($this->doneAdaptations, static fn (string $existing): bool => $existing !== $adaptation));
        $this->doneAdaptations = $done ? [...$remaining, $adaptation] : $remaining;
    }

    /**
     * @return list<string>
     */
    public function pendingAdaptations(): array
    {
        return array_values(array_diff($this->adaptations, $this->doneAdaptations));
    }

    public function displayName(): string
    {
        return $this->format->category()->nameProduct($this->productName);
    }

    public function renameVariant(string $from, string $to): void
    {
        $this->variants = $this->variantSet()->renamed($from, $to)->labels();
    }

    private function variantSet(): ProductVariants
    {
        return ProductVariants::of($this->variants);
    }

    public function usesVariant(string $variant): bool
    {
        return !$this->isProduced() && null !== VariantLabel::find($this->variants, $variant);
    }

    public function linkProduct(Ulid $productId): void
    {
        $this->assertEditable();
        $this->productId = $productId;
    }

    public function isOn(Format $format): bool
    {
        return $this->format === $format;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function format(): Format
    {
        return $this->format;
    }

    public function productName(): string
    {
        return $this->productName;
    }

    public function sellingPrice(): Money
    {
        return $this->sellingPrice;
    }

    /**
     * @return list<string>
     */
    public function variants(): array
    {
        return $this->variants;
    }

    /**
     * @return list<string>
     */
    public function adaptations(): array
    {
        return $this->adaptations;
    }

    /**
     * @return list<string>
     */
    public function doneAdaptations(): array
    {
        return $this->doneAdaptations;
    }

    public function productId(): ?Ulid
    {
        return $this->productId;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
