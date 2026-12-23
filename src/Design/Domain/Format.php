<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\EmptyDesignName;
use App\Identity\Domain\Workspace;
use App\Product\Domain\Category;
use App\Product\Domain\ProductVariants;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'format')]
#[ORM\UniqueConstraint(name: 'format_workspace_name', columns: ['workspace_id', 'name'])]
class Format
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Category $category;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'selling_price_')]
    private Money $sellingPrice;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $variants = [];

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $adaptations = [];

    /**
     * @param list<string> $variants
     * @param list<string> $adaptations
     */
    private function __construct(Workspace $workspace, string $name, Category $category, Money $sellingPrice, array $variants, array $adaptations)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->describe($name, $category, $sellingPrice, $variants, $adaptations);
    }

    /**
     * @param list<string> $variants
     * @param list<string> $adaptations
     */
    public static function create(Workspace $workspace, string $name, Category $category, Money $sellingPrice, array $variants = [], array $adaptations = []): self
    {
        return new self($workspace, $name, $category, $sellingPrice, $variants, $adaptations);
    }

    /**
     * @param list<string> $variants
     * @param list<string> $adaptations
     */
    public function describe(string $name, Category $category, Money $sellingPrice, array $variants, array $adaptations): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyDesignName('format');
        }
        if ($sellingPrice->isNegative()) {
            throw new NegativeAmount('price');
        }

        $this->name = $name;
        $this->category = $category;
        $this->sellingPrice = $sellingPrice;
        $this->variants = $variants;
        $this->adaptations = TextList::clean($adaptations);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function renameVariant(string $from, string $to): void
    {
        $this->variants = ProductVariants::of($this->variants)->renamed($from, $to)->labels();
    }

    public function usesVariant(string $variant): bool
    {
        return null !== VariantLabel::find($this->variants, $variant);
    }

    public function category(): Category
    {
        return $this->category;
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

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
