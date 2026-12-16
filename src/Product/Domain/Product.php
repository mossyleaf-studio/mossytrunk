<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Identity\Domain\Workspace;
use App\Product\Domain\Exception\DuplicateVariant;
use App\Product\Domain\Exception\EmptyProductName;
use App\Product\Domain\Exception\EmptyProductReference;
use App\Product\Domain\Exception\InvalidProduct;
use App\Product\Domain\Exception\NegativeLowStockThreshold;
use App\Product\Domain\Exception\ProductHasNoVariants;
use App\Product\Domain\Exception\ProductReferenceTooLong;
use App\Product\Domain\Exception\SupplyIsNotSold;
use App\Product\Domain\Exception\UnknownVariant;
use App\Product\Domain\Exception\VariantChoiceMissing;
use App\Product\Domain\Exception\VariantRequired;
use App\Reference\Domain\Referenced;
use App\Reference\Domain\ReferenceSubject;
use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\SellableItem;
use App\Shared\Domain\VariantLabel;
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
    public const int DEFAULT_LOW_STOCK_THRESHOLD = 10;
    public const int REFERENCE_MAX_LENGTH = 64;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: self::REFERENCE_MAX_LENGTH)]
    private string $reference;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: ProductType::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ProductType $type;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'selling_price_')]
    private Money $sellingPrice;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'buying_price_')]
    private Money $buyingPrice;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $variants = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, SellingPriceChange> */
    #[ORM\OneToMany(targetEntity: SellingPriceChange::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['since' => 'ASC'])]
    private Collection $priceHistory;

    /** @var Collection<int, ChannelPrice> */
    #[ORM\OneToMany(targetEntity: ChannelPrice::class, mappedBy: 'product', cascade: ['persist'], orphanRemoval: true)]
    private Collection $channelPrices;

    #[ORM\Column(options: ['default' => self::DEFAULT_LOW_STOCK_THRESHOLD])]
    private int $lowStockThreshold = self::DEFAULT_LOW_STOCK_THRESHOLD;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    #[ORM\Column(length: 16, enumType: ProductKind::class, options: ['default' => 'article'])]
    private ProductKind $kind = ProductKind::Article;

    /**
     * @param list<string> $variants
     */
    private function __construct(Workspace $workspace, string $reference, string $name, Money $sellingPrice, ProductType $type, array $variants, \DateTimeImmutable $now, ProductKind $kind = ProductKind::Article)
    {
        $this->id = new Ulid();
        $this->kind = $kind;
        $this->workspace = $workspace;
        $this->createdAt = $now;
        $this->priceHistory = new ArrayCollection();
        $this->channelPrices = new ArrayCollection();
        $this->changeReference($reference);
        $this->rename($name);
        $this->type = $type;
        $this->sellingPrice = Money::zero();
        $this->sellingPrice = $this->prices()->first($sellingPrice, $now);
        $this->buyingPrice = Money::zero();
        foreach ($variants as $variant) {
            $this->addVariant($variant);
        }
    }

    /**
     * @param list<string> $variants
     */
    public static function create(Workspace $workspace, string $reference, string $name, Money $sellingPrice, ProductType $type, \DateTimeImmutable $now, array $variants = []): self
    {
        return new self($workspace, $reference, $name, $sellingPrice, $type, $variants, $now);
    }

    /**
     * @param list<string> $variants
     */
    public static function supply(Workspace $workspace, string $reference, string $name, ProductType $type, \DateTimeImmutable $now, array $variants = []): self
    {
        return new self($workspace, $reference, $name, Money::zero(), $type, $variants, $now, ProductKind::Supply);
    }

    public function kind(): ProductKind
    {
        return $this->kind;
    }

    public function isSupply(): bool
    {
        return ProductKind::Supply === $this->kind;
    }

    private function assertSellable(): void
    {
        if ($this->isSupply()) {
            throw new SupplyIsNotSold($this->displayName());
        }
    }

    private function prices(): ProductPrices
    {
        return new ProductPrices($this, $this->priceHistory, $this->channelPrices, $this->sellingPrice);
    }

    public function changeReference(string $reference): void
    {
        $reference = trim($reference);
        if ('' === $reference) {
            throw new EmptyProductReference();
        }
        if (mb_strlen($reference) > self::REFERENCE_MAX_LENGTH) {
            throw new ProductReferenceTooLong(self::REFERENCE_MAX_LENGTH);
        }

        $this->reference = $reference;
    }

    public function classify(ProductType $type): void
    {
        $this->type = $type;
        foreach ($this->variants as $variant) {
            $type->offerVariant($variant);
        }
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyProductName();
        }

        $this->name = $name;
    }

    public function reprice(Money $sellingPrice, \DateTimeImmutable $now): void
    {
        $this->sellingPrice = $this->prices()->reprice($sellingPrice, $now);
    }

    public function setPriceOn(?Ulid $channelId, Money $price, \DateTimeImmutable $now): void
    {
        $this->assertSellable();
        if (null === $channelId) {
            $this->reprice($price, $now);

            return;
        }

        $this->prices()->setOn($channelId, $price);
    }

    public function followSellingPriceOn(Ulid $channelId): void
    {
        $this->prices()->followCurrentOn($channelId);
    }

    public function priceOn(?Ulid $channelId): Money
    {
        return $this->prices()->on($channelId);
    }

    public function sellableOn(?Ulid $channelId, ?string $variant, ?\DateTimeImmutable $soldAt = null): SellableItem
    {
        $this->assertSellable();

        return $this->sellable($variant)->at($this->prices()->on($channelId, $soldAt));
    }

    public function priceAt(\DateTimeImmutable $moment): Money
    {
        return $this->prices()->at($moment);
    }

    /**
     * @return list<ChannelPrice>
     */
    public function channelPrices(): array
    {
        return $this->prices()->channelPrices();
    }

    public function recordPrice(Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): void
    {
        $this->sellingPrice = $this->prices()->record($price, $since, $now);
    }

    public function amendPrice(Ulid $changeId, Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): void
    {
        $this->sellingPrice = $this->prices()->amend($changeId, $price, $since, $now);
    }

    public function forgetPrice(Ulid $changeId): void
    {
        $this->sellingPrice = $this->prices()->forget($changeId);
    }

    /**
     * @return list<SellingPriceChange>
     */
    public function priceHistory(): array
    {
        return $this->prices()->history();
    }

    public function bought(Money $unitCost): void
    {
        if ($unitCost->isNegative()) {
            throw new NegativeAmount('buying_price');
        }

        $this->buyingPrice = $unitCost;
    }

    public function alertBelow(int $threshold): void
    {
        if ($threshold < 0) {
            throw new NegativeLowStockThreshold();
        }

        $this->lowStockThreshold = $threshold;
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
        return null !== $this->archivedAt || $this->type->isArchived();
    }

    public function isArchivedItself(): bool
    {
        return null !== $this->archivedAt;
    }

    public function assertVariantChosen(): void
    {
        if ([] !== $this->type->variants() && !$this->hasVariants()) {
            throw new VariantChoiceMissing($this->displayName(), $this->type->name());
        }
    }

    /**
     * @return list<string>
     */
    public function activeVariants(): array
    {
        return array_values(array_filter($this->variants, fn (string $variant): bool => !$this->type->isVariantArchived($variant)));
    }

    public function lowStockThreshold(): int
    {
        return $this->lowStockThreshold;
    }

    public function addVariant(string $variant): void
    {
        if ($this->hasVariant(VariantLabel::clean($variant))) {
            throw new DuplicateVariant(trim($variant));
        }

        $this->variants[] = $this->type->offerVariant($variant);
    }

    public function removeVariant(string $variant): void
    {
        $this->variants = array_values(array_filter($this->variants, static fn (string $existing): bool => !VariantLabel::same($existing, $variant)));
    }

    public function renameVariant(string $from, string $to): void
    {
        $this->variants = VariantLabel::renamed($this->variants, $from, $to);
    }

    /**
     * @param list<string> $variants
     */
    public function replaceVariants(array $variants): void
    {
        $previous = $this->variants;
        $this->variants = [];

        try {
            foreach ($variants as $variant) {
                $this->addVariant($variant);
            }
        } catch (InvalidProduct|EmptyVariant $exception) {
            $this->variants = $previous;

            throw $exception;
        }
    }

    public function sellable(?string $variant): SellableItem
    {
        $variant = OptionalText::of($variant);

        if ($this->hasVariants()) {
            if (null === $variant) {
                throw new VariantRequired($this->displayName());
            }
            $variant = $this->variantNamed($variant) ?? throw new UnknownVariant($this->displayName(), $variant);
        } elseif (null !== $variant) {
            throw new ProductHasNoVariants($this->displayName());
        }

        return new SellableItem($this->id, $variant, $this->displayName(), $this->sellingPrice, $this->buyingPrice, $this->type->id());
    }

    public function hasVariants(): bool
    {
        return [] !== $this->variants;
    }

    public function sells(?string $variant): bool
    {
        return VariantLabel::offers($this->variants, $variant);
    }

    public function hasVariant(string $variant): bool
    {
        return null !== $this->variantNamed($variant);
    }

    public function variantNamed(string $variant): ?string
    {
        return VariantLabel::find($this->variants, $variant);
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
        return ProductReferenceSubject::of($this->type, $this->name, $this->createdAt);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function displayName(): string
    {
        return $this->type->nameProduct($this->name);
    }

    public function type(): ProductType
    {
        return $this->type;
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
        return $this->variants;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
