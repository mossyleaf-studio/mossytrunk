<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\AdaptationsPending;
use App\Design\Domain\Exception\AlreadyDeclined;
use App\Design\Domain\Exception\DesignHasProducts;
use App\Design\Domain\Exception\EmptyDesignName;
use App\Design\Domain\Exception\NothingToValidate;
use App\Design\Domain\Exception\SameProductTwice;
use App\Identity\Domain\Workspace;
use App\Product\Domain\ProductType;
use App\Shared\Domain\Exception\NotFound;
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
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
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
        $this->assertNotDeclinedOn($gabarit);

        $declination = new Declination($this, $gabarit, $now);
        $this->declinations->add($declination);
        $this->status = DesignStatus::InProgress;
        $this->current = true;

        return $declination;
    }

    /**
     * @param list<string> $variants
     */
    public function adopt(Gabarit $gabarit, Ulid $productId, string $productName, Money $sellingPrice, array $variants, \DateTimeImmutable $at): Declination
    {
        $this->assertNotDeclinedOn($gabarit);

        $declination = new Declination($this, $gabarit, $at);
        $declination->adopt($productId, $productName, $sellingPrice, $variants);
        $this->declinations->add($declination);
        if ([] === $this->pendingDeclinations()) {
            $this->markValidated($at);
        }

        return $declination;
    }

    public function withdraw(Ulid $declinationId): void
    {
        $this->declinations->removeElement($this->declination($declinationId));
        if ([] === $this->pendingDeclinations() && [] !== $this->declinations()) {
            $this->status = DesignStatus::Validated;
        }
    }

    /**
     * @param list<string> $variants
     */
    public function adjust(Ulid $declinationId, string $productName, Money $sellingPrice, array $variants): void
    {
        $declination = $this->declination($declinationId);
        $declination->assertEditable();
        $declination->adjust($productName, $sellingPrice, $variants);
    }

    public function tick(Ulid $declinationId, string $adaptation, bool $done): void
    {
        $declination = $this->declination($declinationId);
        $declination->assertEditable();
        $declination->tick($adaptation, $done);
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

        $names = [];
        foreach ($this->declinations() as $declination) {
            $key = mb_strtolower($declination->displayName());
            if (isset($names[$key])) {
                throw new SameProductTwice($declination->displayName());
            }
            $names[$key] = true;
        }
        foreach ($pending as $declination) {
            $count = \count($declination->pendingAdaptations());
            if ($count > 0) {
                throw new AdaptationsPending($declination->displayName(), $count);
            }
        }

        $this->markValidated($validatedAt);

        return $pending;
    }

    /**
     * @return list<Declination>
     */
    public function pendingDeclinations(): array
    {
        return array_values(array_filter($this->declinations(), static fn (Declination $declination): bool => !$declination->isProduced()));
    }

    public function isReadyToValidate(): bool
    {
        $pending = $this->pendingDeclinations();

        return [] !== $pending && [] === array_filter($pending, static fn (Declination $declination): bool => [] !== $declination->pendingAdaptations());
    }

    public function hasProducts(): bool
    {
        return \count($this->pendingDeclinations()) < \count($this->declinations());
    }

    public function assertRemovable(): void
    {
        if ($this->hasProducts()) {
            throw new DesignHasProducts($this->name);
        }
    }

    private function markValidated(\DateTimeImmutable $at): void
    {
        $this->status = DesignStatus::Validated;
        $this->validatedAt = $at;
        $this->current = false;
    }

    public function isDeclinedOn(Gabarit $gabarit): bool
    {
        return $this->declinations->exists(static fn (int $key, Declination $declination): bool => $declination->isOn($gabarit));
    }

    private function assertNotDeclinedOn(Gabarit $gabarit): void
    {
        if ($this->isDeclinedOn($gabarit)) {
            throw new AlreadyDeclined($gabarit->name());
        }
    }

    public function renameVariant(ProductType $type, string $from, string $to): void
    {
        foreach ($this->declinations as $declination) {
            if ($declination->gabarit()->type() === $type) {
                $declination->renameVariant($from, $to);
            }
        }
    }

    public function usesVariant(ProductType $type, string $variant): bool
    {
        return $this->declinations->exists(static fn (int $key, Declination $declination): bool => $declination->gabarit()->type() === $type && $declination->usesVariant($variant));
    }

    public function declination(Ulid $declinationId): Declination
    {
        return $this->declinations->findFirst(static fn (int $key, Declination $declination): bool => $declination->id()->equals($declinationId))
            ?? throw new NotFound('adaptation', (string) $declinationId);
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
        return array_values($this->declinations->toArray());
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
