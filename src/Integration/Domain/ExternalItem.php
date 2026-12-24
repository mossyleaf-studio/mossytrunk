<?php

declare(strict_types=1);

namespace App\Integration\Domain;

use App\Identity\Domain\Workspace;
use App\Integration\Domain\Exception\EmptyItemLink;
use App\Integration\Domain\Exception\ExternalTextTooLong;
use App\Integration\Domain\Exception\NonPositiveLinkedQuantity;
use App\Shared\Domain\ItemKey;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'external_item')]
#[ORM\UniqueConstraint(name: 'external_item_workspace_service_key', columns: ['workspace_id', 'service', 'item_key'])]
class ExternalItem
{
    public const int TEXT_MAX_LENGTH = 255;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 32)]
    private string $service;

    #[ORM\Column(length: 300)]
    private string $itemKey;

    #[ORM\Column(length: self::TEXT_MAX_LENGTH)]
    private string $externalRef;

    #[ORM\Column(length: self::TEXT_MAX_LENGTH)]
    private string $label;

    #[ORM\Column(length: self::TEXT_MAX_LENGTH, nullable: true)]
    private ?string $variation;

    /** @var Collection<int, ExternalItemComponent> */
    #[ORM\OneToMany(targetEntity: ExternalItemComponent::class, mappedBy: 'item', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $components;

    #[ORM\Column]
    private bool $outsideCatalogue = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $seenAt;

    private function __construct(Workspace $workspace, string $service, string $itemKey, string $externalRef, string $label, ?string $variation, \DateTimeImmutable $seenAt)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->service = $service;
        $this->itemKey = $itemKey;
        $this->externalRef = self::fit($externalRef);
        $this->label = self::fit($label);
        $this->variation = null === $variation ? null : self::fit($variation);
        $this->seenAt = $seenAt;
        $this->components = new ArrayCollection();
    }

    public static function seen(Workspace $workspace, string $service, string $itemKey, string $externalRef, string $label, ?string $variation, \DateTimeImmutable $seenAt): self
    {
        return new self($workspace, $service, $itemKey, $externalRef, $label, $variation, $seenAt);
    }

    public static function keyOf(string $externalRef, ?string $variation): string
    {
        return hash('sha256', $externalRef.'|'.mb_strtolower(trim((string) $variation)));
    }

    public function seenAgain(string $label, \DateTimeImmutable $seenAt): void
    {
        $this->label = self::fit($label);
        $this->seenAt = $seenAt;
    }

    private static function fit(string $text): string
    {
        if (mb_strlen($text) > self::TEXT_MAX_LENGTH) {
            throw new ExternalTextTooLong(self::TEXT_MAX_LENGTH);
        }

        return $text;
    }

    public function link(ItemKey $key): void
    {
        $this->unlink();
        $this->place($key, 1);
    }

    /**
     * @param list<LinkedComponent> $components
     */
    public function linkAll(array $components): void
    {
        if ([] === $components) {
            throw new EmptyItemLink();
        }
        foreach ($components as $component) {
            if ($component->quantity < 1) {
                throw new NonPositiveLinkedQuantity($component->label);
            }
        }

        $this->unlink();
        foreach ($components as $component) {
            $this->place($component->item, $component->quantity);
        }
    }

    public function relink(ItemKey $from, ItemKey $to): void
    {
        $moved = $this->components->findFirst(static fn (int $key, ExternalItemComponent $component): bool => $component->isFor($from));
        if (null === $moved) {
            return;
        }

        $this->components->removeElement($moved);
        $this->place($to, $moved->quantity());
    }

    private function place(ItemKey $item, int $quantity): void
    {
        $twin = $this->components->findFirst(static fn (int $key, ExternalItemComponent $component): bool => $component->isFor($item));
        if (null === $twin) {
            $this->components->add(new ExternalItemComponent($this, $item, $quantity));

            return;
        }

        $twin->absorb($quantity);
    }

    public function unlink(): void
    {
        $this->components->clear();
        $this->outsideCatalogue = false;
    }

    public function markOutsideCatalogue(): void
    {
        $this->unlink();
        $this->outsideCatalogue = true;
    }

    public function isOutsideCatalogue(): bool
    {
        return $this->outsideCatalogue;
    }

    public function isLinked(): bool
    {
        return $this->outsideCatalogue || !$this->components->isEmpty();
    }

    public function isSingle(): bool
    {
        $components = $this->components();

        return 1 === \count($components) && 1 === $components[0]->quantity();
    }

    /**
     * @return list<ExternalItemComponent>
     */
    public function components(): array
    {
        return array_values($this->components->toArray());
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function service(): string
    {
        return $this->service;
    }

    public function itemKey(): string
    {
        return $this->itemKey;
    }

    public function externalRef(): string
    {
        return $this->externalRef;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function variation(): ?string
    {
        return $this->variation;
    }

    public function seenAt(): \DateTimeImmutable
    {
        return $this->seenAt;
    }
}
