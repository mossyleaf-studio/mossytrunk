<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Identity\Domain\Workspace;
use App\Product\Domain\Exception\EmptyProductName;
use App\Reference\Domain\Referenced;
use App\Reference\Domain\ReferenceSubject;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Shared\Domain\SellableItem;
use App\Shared\Domain\VariantSide;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'product')]
#[ORM\UniqueConstraint(name: 'product_workspace_reference', columns: ['workspace_id', 'reference'])]
class Product implements Referenced
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: Reference::MAX_LENGTH)]
    private string $reference;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Category $category;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'selling_price_')]
    private Money $sellingPrice;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'buying_price_')]
    private Money $buyingPrice;

    #[ORM\Embedded(class: ProductVariants::class, columnPrefix: false)]
    private ProductVariants $variants;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, SellingPriceChange> */
    #[ORM\OneToMany(targetEntity: SellingPriceChange::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['since' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $priceHistory;

    /** @var Collection<int, ChannelPrice> */
    #[ORM\OneToMany(targetEntity: ChannelPrice::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    private Collection $channelPrices;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    #[ORM\Column(length: 16, enumType: ProductKind::class, options: ['default' => 'article'])]
    private ProductKind $kind = ProductKind::Article;

    /**
     * @param list<string> $variants
     */
    private function __construct(Workspace $workspace, string $reference, string $name, Money $sellingPrice, Category $category, array $variants, \DateTimeImmutable $now)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->createdAt = $now;
        $this->priceHistory = new ArrayCollection();
        $this->channelPrices = new ArrayCollection();
        $this->changeReference(Reference::of($reference));
        $this->rename($name);
        $this->category = $category;
        $this->sellingPrice = Money::zero();
        $this->buyingPrice = Money::zero();
        $this->variants = ProductVariants::of([])->replacedBy($variants);
        $this->prices()->first($sellingPrice, $now);
    }

    /**
     * @param list<string> $variants
     */
    public static function create(Workspace $workspace, string $reference, string $name, Money $sellingPrice, Category $category, \DateTimeImmutable $now, array $variants = []): self
    {
        return new self($workspace, $reference, $name, $sellingPrice, $category, $variants, $now);
    }

    /**
     * @param list<string> $variants
     */
    public static function supply(Workspace $workspace, string $reference, string $name, Category $category, \DateTimeImmutable $now, array $variants = []): self
    {
        $product = new self($workspace, $reference, $name, Money::zero(), $category, $variants, $now);
        $product->kind = ProductKind::Supply;

        return $product;
    }

    public function kind(): ProductKind
    {
        return $this->kind;
    }

    public function isSupply(): bool
    {
        return ProductKind::Supply === $this->kind;
    }

    public function prices(): ProductPrices
    {
        return new ProductPrices($this, $this->priceHistory, $this->channelPrices, $this->sellingPrice, fn (Money $price) => $this->sellingPrice = $price);
    }

    public function changeReference(Reference $reference): void
    {
        $this->reference = $reference->value;
    }

    public function classify(Category $category): void
    {
        $this->category = $category;
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyProductName();
        }

        $this->name = $name;
    }

    public function bought(Money $unitCost): void
    {
        if ($unitCost->isNegative()) {
            throw new NegativeAmount('buying_price');
        }

        $this->buyingPrice = $unitCost;
    }

    public function archive(\DateTimeImmutable $at): void
    {
        $this->archivedAt ??= $at;
    }

    public function restore(): void
    {
        $this->archivedAt = null;
    }

    public function isArchived(): bool
    {
        return null !== $this->archivedAt || $this->category->isArchived();
    }

    public function isArchivedItself(): bool
    {
        return null !== $this->archivedAt;
    }

    public function assertVariantChosen(): void
    {
        $this->variants->assertChosenAmong($this->category, $this->displayName());
    }

    /**
     * @return list<string>
     */
    public function activeVariants(): array
    {
        return $this->variants->activeIn($this->category);
    }

    public function archiveVariant(string $option, bool $archived): void
    {
        $this->variants = $this->variants->archiving($option, $archived);
    }

    public function addVariant(string $variant): void
    {
        $this->variants = $this->variants->with($variant);
    }

    public function removeVariant(string $variant): void
    {
        $this->variants = $this->variants->without($variant);
    }

    public function renameVariant(string $from, string $to, VariantSide $side): void
    {
        $this->variants = $this->variants->renamed($from, $to, $side, $this->category->variants());
    }

    /**
     * @param list<string> $variants
     */
    public function replaceVariants(array $variants): void
    {
        $this->variants = $this->variants->replacedBy($variants);
    }

    public function sellable(?string $variant): SellableItem
    {
        $variant = $this->variants->chosen($variant, $this->displayName());

        return new SellableItem($this->id, $variant, $this->displayName(), $this->prices()->current($variant), $this->buyingPrice, $this->category->id());
    }

    public function hasVariants(): bool
    {
        return $this->variants->any();
    }

    public function sells(?string $variant): bool
    {
        return $this->variants->offers($variant);
    }

    public function variantNamed(string $variant): ?string
    {
        return $this->variants->named($variant);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function referenceSubject(): ReferenceSubject
    {
        return ProductReferenceSubject::of($this->category, $this->name, $this->createdAt);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function displayName(): string
    {
        return $this->category->nameProduct($this->name);
    }

    public function category(): Category
    {
        return $this->category;
    }

    public function sellingPrice(): Money
    {
        return $this->sellingPrice;
    }

    public function buyingPrice(): Money
    {
        return $this->buyingPrice;
    }

    /**
     * @return list<string>
     */
    public function variants(): array
    {
        return $this->variants->labels();
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
