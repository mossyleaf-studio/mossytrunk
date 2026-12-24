<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\CommissionAlreadyPaid;
use App\Commission\Domain\Exception\CommissionNotPaid;
use App\Commission\Domain\Exception\CommissionWithoutLine;
use App\Commission\Domain\Exception\EmptyCommissionTitle;
use App\Commission\Domain\Exception\PaymentInTheFuture;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'commission')]
class Commission
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Customer $customer;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $date;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidOn = null;

    /** @var Collection<int, CommissionLine> */
    #[ORM\OneToMany(targetEntity: CommissionLine::class, mappedBy: 'commission', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $lines;

    /**
     * @param list<CommissionItem> $items
     */
    private function __construct(Workspace $workspace, Customer $customer, string $title, \DateTimeImmutable $date, ?string $note, array $items)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->lines = new ArrayCollection();
        $this->describe($customer, $title, $date, $note, $items);
    }

    /**
     * @param list<CommissionItem> $items
     */
    public static function create(Workspace $workspace, Customer $customer, string $title, \DateTimeImmutable $date, ?string $note, array $items): self
    {
        return new self($workspace, $customer, $title, $date, $note, $items);
    }

    /**
     * @param list<CommissionItem> $items
     */
    public function describe(Customer $customer, string $title, \DateTimeImmutable $date, ?string $note, array $items): void
    {
        $title = trim($title);
        if ('' === $title) {
            throw new EmptyCommissionTitle();
        }
        if ([] === $items) {
            throw new CommissionWithoutLine();
        }
        $lines = array_map(fn (int $position, CommissionItem $item): CommissionLine => new CommissionLine($this, $item, $position), array_keys($items), $items);

        $this->customer = $customer;
        $this->title = $title;
        $this->date = $date;
        $this->note = OptionalText::of($note);
        $this->lines->clear();
        foreach ($lines as $line) {
            $this->lines->add($line);
        }
    }

    public function markPaid(\DateTimeImmutable $day, \DateTimeImmutable $now): void
    {
        if ($this->isPaid()) {
            throw new CommissionAlreadyPaid();
        }
        if ($day->format('Y-m-d') > BusinessTime::day($now)) {
            throw new PaymentInTheFuture();
        }

        $this->paidOn = $day;
    }

    public function undoPayment(): void
    {
        if (!$this->isPaid()) {
            throw new CommissionNotPaid();
        }

        $this->paidOn = null;
    }

    public function isPaid(): bool
    {
        return null !== $this->paidOn;
    }

    public function total(): Money
    {
        return Money::sum(array_map(static fn (CommissionLine $line): Money => $line->total(), $this->lines()));
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function customer(): Customer
    {
        return $this->customer;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function date(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    public function paidOn(): ?\DateTimeImmutable
    {
        return $this->paidOn;
    }

    /**
     * @return list<CommissionLine>
     */
    public function lines(): array
    {
        return array_values($this->lines->toArray());
    }
}
