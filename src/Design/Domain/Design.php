<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\NothingToValidate;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'design')]
class Design
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: DesignCollection::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?DesignCollection $collection = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(length: 16, enumType: DesignStatus::class)]
    private DesignStatus $status = DesignStatus::InProgress;

    #[ORM\Column]
    private bool $current = true;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validatedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Embedded(class: DesignVariants::class, columnPrefix: false)]
    private DesignVariants $variants;

    /** @var Collection<int, Rendition> */
    #[ORM\OneToMany(targetEntity: Rendition::class, mappedBy: 'design', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $renditions;

    private function __construct(Workspace $workspace, string $name, ?DesignCollection $collection, ?string $notes, \DateTimeImmutable $now)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->createdAt = $now;
        $this->renditions = new ArrayCollection();
        $this->variants = DesignVariants::none();
        $this->describe($name, $collection, $notes);
    }

    public static function start(Workspace $workspace, string $name, \DateTimeImmutable $now, ?DesignCollection $collection = null, ?string $notes = null): self
    {
        return new self($workspace, $name, $collection, $notes, $now);
    }

    public function describe(string $name, ?DesignCollection $collection, ?string $notes): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyDesignName('design');
        }

        $this->name = $name;
        $this->collection = $collection;
        $this->notes = OptionalText::of($notes);
    }

    public function leaveCollection(): void
    {
        $this->collection = null;
    }

    public function workOn(bool $current): void
    {
        $this->current = $current && !$this->isValidated();
    }

    public function decline(Format $format, \DateTimeImmutable $now): Rendition
    {
        $this->renditionSet()->assertNotDeclinedOn($format);

        $rendition = new Rendition($this, $format, $now);
        $this->renditionSet()->add($rendition);
        $this->renditionSet()->nameApart($format);
        $this->markInProgress();

        return $rendition;
    }

    /**
     * @param list<string> $variants
     */
    public function adopt(Format $format, Ulid $productId, string $productName, Money $sellingPrice, array $variants, \DateTimeImmutable $at): Rendition
    {
        $this->renditionSet()->assertNotDeclinedOn($format);

        $rendition = new Rendition($this, $format, $at);
        $rendition->adopt($productId, $productName, $sellingPrice);
        $this->renditionSet()->add($rendition);
        $this->variants = $this->variants->joinedBy($variants);
        if ($this->renditionSet()->isComplete()) {
            $this->markValidated($at);
        }

        return $rendition;
    }

    public function withdraw(Ulid $renditionId, \DateTimeImmutable $now): void
    {
        $this->renditionSet()->remove($renditionId);
        if (!$this->isValidated() && $this->renditionSet()->isComplete()) {
            $this->markValidated($now);
        }
    }

    public function adjust(Ulid $renditionId, string $productName, Money $sellingPrice): void
    {
        $this->rendition($renditionId)->adjust($productName, $sellingPrice);
    }

    public function tick(Ulid $renditionId, string $adaptation, bool $done): void
    {
        $this->rendition($renditionId)->tick($adaptation, $done);
    }

    /**
     * @return list<Rendition>
     */
    public function validate(\DateTimeImmutable $validatedAt): array
    {
        $pending = $this->pendingRenditions();
        if ([] === $pending) {
            throw new NothingToValidate($this->name);
        }

        $this->renditionSet()->assertDistinctNames();
        foreach ($pending as $rendition) {
            $rendition->assertAdapted();
        }

        $this->markValidated($validatedAt);

        return $pending;
    }

    public function produced(Ulid $renditionId, Ulid $productId): void
    {
        $this->rendition($renditionId)->linkProduct($productId);
    }

    /**
     * @return list<Rendition>
     */
    public function pendingRenditions(): array
    {
        return $this->renditionSet()->pending();
    }

    public function isReadyToValidate(): bool
    {
        return $this->renditionSet()->isReadyToValidate();
    }

    public function hasProducts(): bool
    {
        return $this->renditionSet()->hasProducts();
    }

    private function markInProgress(): void
    {
        $this->status = DesignStatus::InProgress;
        $this->current = true;
    }

    private function markValidated(\DateTimeImmutable $at): void
    {
        $this->status = DesignStatus::Validated;
        $this->validatedAt = $at;
        $this->current = false;
    }

    public function addVariant(string $label): void
    {
        $this->variants = $this->variants->with($label);
    }

    public function renameVariant(string $from, string $to): void
    {
        $this->variants = $this->variants->renamed($this->variants->known($from, $this->name), $to);
    }

    public function archiveVariant(string $label, bool $archived): void
    {
        $this->variants = $this->variants->archiving($this->variants->known($label, $this->name), $archived);
    }

    public function removeVariant(string $label): void
    {
        $this->variants = $this->variants->without($this->variants->known($label, $this->name));
    }

    public function variants(): DesignVariants
    {
        return $this->variants;
    }

    /**
     * @return list<Ulid>
     */
    public function productIds(): array
    {
        return $this->renditionSet()->productIds();
    }

    public function rendition(Ulid $renditionId): Rendition
    {
        return $this->renditionSet()->rendition($renditionId);
    }

    public function isValidated(): bool
    {
        return DesignStatus::Validated === $this->status;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function collection(): ?DesignCollection
    {
        return $this->collection;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function status(): DesignStatus
    {
        return $this->status;
    }

    public function isCurrent(): bool
    {
        return $this->current;
    }

    public function validatedAt(): ?\DateTimeImmutable
    {
        return $this->validatedAt;
    }

    /**
     * @return list<Rendition>
     */
    public function renditions(): array
    {
        return $this->renditionSet()->all();
    }

    private function renditionSet(): Renditions
    {
        return Renditions::of($this->renditions);
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
