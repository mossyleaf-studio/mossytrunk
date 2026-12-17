<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\NothingToValidate;
use App\Identity\Domain\Workspace;
use App\Product\Domain\ProductType;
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

    /** @var Collection<int, Declination> */
    #[ORM\OneToMany(targetEntity: Declination::class, mappedBy: 'design', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $declinations;

    private function __construct(Workspace $workspace, string $name, ?DesignCollection $collection, ?string $notes, \DateTimeImmutable $now)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->createdAt = $now;
        $this->declinations = new ArrayCollection();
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

    public function decline(Gabarit $gabarit, \DateTimeImmutable $now): Declination
    {
        $this->declinationSet()->assertNotDeclinedOn($gabarit);

        $declination = new Declination($this, $gabarit, $now);
        $this->declinationSet()->add($declination);
        $this->markInProgress();

        return $declination;
    }

    /**
     * @param list<string> $variants
     */
    public function adopt(Gabarit $gabarit, Ulid $productId, string $productName, Money $sellingPrice, array $variants, \DateTimeImmutable $at): Declination
    {
        $this->declinationSet()->assertNotDeclinedOn($gabarit);

        $declination = new Declination($this, $gabarit, $at);
        $declination->adopt($productId, $productName, $sellingPrice, $variants);
        $this->declinationSet()->add($declination);
        if ($this->declinationSet()->isComplete()) {
            $this->markValidated($at);
        }

        return $declination;
    }

    public function withdraw(Ulid $declinationId, \DateTimeImmutable $now): void
    {
        $this->declinationSet()->remove($declinationId);
        if (!$this->isValidated() && $this->declinationSet()->isComplete()) {
            $this->markValidated($now);
        }
    }

    /**
     * @param list<string> $variants
     */
    public function adjust(Ulid $declinationId, string $productName, Money $sellingPrice, array $variants): void
    {
        $this->declination($declinationId)->adjust($productName, $sellingPrice, $variants);
    }

    public function tick(Ulid $declinationId, string $adaptation, bool $done): void
    {
        $this->declination($declinationId)->tick($adaptation, $done);
    }

    /**
     * @return list<Declination>
     */
    public function validate(\DateTimeImmutable $validatedAt): array
    {
        $pending = $this->pendingDeclinations();
        if ([] === $pending) {
            throw new NothingToValidate($this->name);
        }

        $this->declinationSet()->assertDistinctNames();
        foreach ($pending as $declination) {
            $declination->assertAdapted();
        }

        $this->markValidated($validatedAt);

        return $pending;
    }

    public function produced(Ulid $declinationId, Ulid $productId): void
    {
        $this->declination($declinationId)->linkProduct($productId);
    }

    /**
     * @return list<Declination>
     */
    public function pendingDeclinations(): array
    {
        return $this->declinationSet()->pending();
    }

    public function isReadyToValidate(): bool
    {
        return $this->declinationSet()->isReadyToValidate();
    }

    public function hasProducts(): bool
    {
        return $this->declinationSet()->hasProducts();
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

    public function renameVariant(ProductType $type, string $from, string $to): void
    {
        $this->declinationSet()->renameVariant($type, $from, $to);
    }

    public function usesVariant(ProductType $type, string $variant): bool
    {
        return $this->declinationSet()->usesVariant($type, $variant);
    }

    public function declination(Ulid $declinationId): Declination
    {
        return $this->declinationSet()->declination($declinationId);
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
     * @return list<Declination>
     */
    public function declinations(): array
    {
        return $this->declinationSet()->all();
    }

    private function declinationSet(): Declinations
    {
        return Declinations::of($this->declinations);
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
