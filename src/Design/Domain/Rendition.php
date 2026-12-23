<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\DesignVariantIsAFormat;
use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\RenditionAlreadyProduced;
use App\Product\Domain\Category;
use App\Product\Domain\ProductVariants;
use App\Product\Domain\UsualPrices;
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

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Category $category;

    #[ORM\Column(length: 255)]
    private string $productName;

    /** @var array<string, int> */
    #[ORM\Column(type: Types::JSON)]
    private array $prices = [];

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $productId = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(Design $design, Category $category, \DateTimeImmutable $now)
    {
        $this->id = new Ulid();
        $this->design = $design;
        $this->category = $category;
        $this->createdAt = $now;

        $prices = [];
        foreach ([] === $category->variants() ? [''] : $category->activeVariants() as $format) {
            $prices[$format] = $category->usualPrice($format)?->amount() ?? 0;
        }
        $this->adjust($design->name(), $prices);
    }

    /**
     * @param array<string> $variants
     */
    public function assertNoFormatAmong(array $variants): void
    {
        foreach ($variants as $variant) {
            if (null !== VariantLabel::find($this->category->variants(), $variant)) {
                throw new DesignVariantIsAFormat($variant, $this->category->name());
            }
        }
    }

    /**
     * @param array<string, int> $prices
     */
    public function adopt(Ulid $productId, string $productName, array $prices): void
    {
        $this->assertEditable();
        $this->productName = $productName;
        $this->prices = $prices;
        $this->productId = $productId;
    }

    public function isProduced(): bool
    {
        return null !== $this->productId;
    }

    /**
     * @param array<string, int> $prices
     */
    public function adjust(string $productName, array $prices): void
    {
        $this->assertEditable();
        $productName = trim($productName);
        if ('' === $productName) {
            throw new EmptyDesignName('product');
        }
        $kept = UsualPrices::of($prices)->keeping($this->category->variants())->all();
        $this->assertFormatAmong(self::formatsOf($kept), $productName);

        $this->productName = $productName;
        $this->prices = $kept;
    }

    public function assertFormatChosen(): void
    {
        $this->assertFormatAmong($this->formats(), $this->productName);
    }

    /**
     * @param list<string> $formats
     */
    private function assertFormatAmong(array $formats, string $productName): void
    {
        ProductVariants::of($formats)->assertChosenAmong($this->category, $this->category->nameProduct($productName));
    }

    private function assertEditable(): void
    {
        if ($this->isProduced()) {
            throw new RenditionAlreadyProduced($this->displayName());
        }
    }

    /**
     * @param list<string> $variants
     *
     * @return list<string>
     */
    public function soldAs(array $variants): array
    {
        $formats = $this->formats();
        if ([] === $formats || [] === $variants) {
            return [] === $formats ? $variants : $formats;
        }
        $labels = [];
        foreach ($formats as $format) {
            foreach ($variants as $variant) {
                $labels[] = VariantLabel::compose($format, $variant);
            }
        }

        return $labels;
    }

    public function displayName(): string
    {
        return $this->category->nameProduct($this->productName);
    }

    public function renameVariant(string $from, string $to): void
    {
        $this->prices = UsualPrices::of($this->prices)->renamed($from, $to)->all();
    }

    public function usesVariant(string $variant): bool
    {
        return !$this->isProduced() && null !== VariantLabel::find($this->formats(), $variant);
    }

    public function linkProduct(Ulid $productId): void
    {
        $this->assertEditable();
        $this->productId = $productId;
    }

    public function isOn(Category $category): bool
    {
        return $this->category === $category;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function category(): Category
    {
        return $this->category;
    }

    public function productName(): string
    {
        return $this->productName;
    }

    /**
     * @return array<string, int>
     */
    public function prices(): array
    {
        return $this->prices;
    }

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return self::formatsOf($this->prices);
    }

    public function productId(): ?Ulid
    {
        return $this->productId;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @param array<string, int> $prices
     *
     * @return list<string>
     */
    private static function formatsOf(array $prices): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys($prices)), static fn (string $format): bool => '' !== $format));
    }
}
