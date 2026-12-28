<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\EmptyEventLocation;
use App\Event\Domain\Exception\EmptyEventName;
use App\Event\Domain\Exception\NegativeEventFigure;
use App\Event\Domain\Exception\ReschedulingStrandsExpense;
use App\Event\Domain\Exception\SharingEndsBeforeEvent;
use App\Event\Domain\Exception\UnknownDonation;
use App\Event\Domain\Exception\UnknownExpense;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\ReadyMargin;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'event')]
class Event
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 255)]
    private string $location;

    #[ORM\Embedded(class: DateRange::class, columnPrefix: 'period_')]
    private DateRange $period;

    #[ORM\Column(nullable: true)]
    private ?int $readyDaysBefore = null;

    #[ORM\Column]
    private int $priority = 0;

    #[ORM\Column(nullable: true)]
    private ?int $attendance = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(length: 20, enumType: EventStatus::class)]
    private EventStatus $status = EventStatus::Confirmed;

    #[ORM\Column]
    private bool $approximate = false;

    #[ORM\Embedded(class: EventApplication::class, columnPrefix: 'application_')]
    private EventApplication $application;

    /** @var Collection<int, Expense> */
    #[ORM\OneToMany(targetEntity: Expense::class, mappedBy: 'event', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $expenses;

    /** @var Collection<int, Donation> */
    #[ORM\OneToMany(targetEntity: Donation::class, mappedBy: 'event', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $donations;

    private function __construct(Ulid $id, Workspace $workspace, string $name, string $location, DateRange $period)
    {
        $this->id = $id;
        $this->workspace = $workspace;
        $this->expenses = new ArrayCollection();
        $this->donations = new ArrayCollection();
        $this->describe($name, $location);
        $this->ensureExpensesFit($period);
        $this->period = $period;
        $this->application = EventApplication::of();
    }

    public static function schedule(Workspace $workspace, string $name, string $location, DateRange $period): self
    {
        return new self(new Ulid(), $workspace, $name, $location, $period);
    }

    public function describe(string $name, string $location): void
    {
        $name = trim($name);
        $location = trim($location);

        if ('' === $name) {
            throw new EmptyEventName();
        }
        if ('' === $location) {
            throw new EmptyEventLocation();
        }

        $this->name = $name;
        $this->location = $location;
    }

    public function reschedule(EventTerms $terms): void
    {
        $this->ensureExpensesFit($terms->period);
        $this->period = $terms->period;
        $this->status = $terms->status;
        $this->approximate = $terms->approximate;
        $this->application = $terms->application;
    }

    public function isConfirmed(): bool
    {
        return EventStatus::Confirmed === $this->status;
    }

    public function status(): EventStatus
    {
        return $this->status;
    }

    public function isApproximate(): bool
    {
        return $this->approximate;
    }

    public function application(): EventApplication
    {
        return $this->application;
    }

    private function ensureExpensesFit(DateRange $period): void
    {
        foreach ($this->expenses as $expense) {
            if ($expense->spread()->endsBefore($period->start())) {
                throw new ReschedulingStrandsExpense($expense->label());
            }
        }
    }

    public function planReadiness(?int $daysBefore): void
    {
        $this->readyDaysBefore = null === $daysBefore ? null : ReadyMargin::days($daysBefore);
    }

    public function readyDaysBefore(): ?int
    {
        return $this->readyDaysBefore;
    }

    public function readyBy(int $workspaceDaysBefore): \DateTimeImmutable
    {
        return BusinessTime::midnightOfDate($this->period->start())->modify(\sprintf('-%d days', $this->readyDaysBefore ?? $workspaceDaysBefore));
    }

    public function weigh(int $priority, ?int $attendance, ?string $notes): void
    {
        if ($priority < 0 || $attendance < 0) {
            throw new NegativeEventFigure();
        }

        $this->priority = $priority;
        $this->attendance = $attendance;
        $this->notes = OptionalText::of($notes);
    }

    public function priority(): int
    {
        return $this->priority;
    }

    public function attendance(): ?int
    {
        return $this->attendance;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function addExpense(string $label, Money $amount, \DateTimeImmutable $now, ?ExpenseSpread $spread = null): Expense
    {
        $expense = new Expense($this, $label, $amount, $this->fitting($spread ?? ExpenseSpread::none()), $now);
        $this->expenses->add($expense);

        return $expense;
    }

    public function reviseExpense(Ulid $expenseId, string $label, Money $amount, ?ExpenseSpread $spread = null): void
    {
        $this->expense($expenseId)->revise($label, $amount, $this->fitting($spread ?? ExpenseSpread::none()));
    }

    private function fitting(ExpenseSpread $spread): ExpenseSpread
    {
        if ($spread->endsBefore($this->period->start())) {
            throw new SharingEndsBeforeEvent();
        }

        return $spread;
    }

    public function removeExpense(Ulid $expenseId): void
    {
        $this->expenses->removeElement($this->expense($expenseId));
    }

    private function expense(Ulid $expenseId): Expense
    {
        return $this->expenses->findFirst(static fn (int $key, Expense $expense): bool => $expense->id()->equals($expenseId))
            ?? throw new UnknownExpense((string) $expenseId);
    }

    public function receiveDonation(?string $label, Money $amount, \DateTimeImmutable $now): Donation
    {
        $donation = new Donation($this, $label, $amount, $now);
        $this->donations->add($donation);

        return $donation;
    }

    public function removeDonation(Ulid $donationId): void
    {
        $this->donations->removeElement(
            $this->donations->findFirst(static fn (int $key, Donation $donation): bool => $donation->id()->equals($donationId))
                ?? throw new UnknownDonation((string) $donationId),
        );
    }

    /**
     * @return list<Donation>
     */
    public function donations(): array
    {
        return array_values($this->donations->toArray());
    }

    public function donationsTotal(): Money
    {
        return Money::sum(array_map(static fn (Donation $donation): Money => $donation->amount(), $this->donations()));
    }

    public function timingOn(\DateTimeImmutable $today): EventTiming
    {
        return match (true) {
            $this->period->isAfter($today) => EventTiming::Upcoming,
            $this->period->isBefore($today) => EventTiming::Past,
            default => EventTiming::Ongoing,
        };
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function location(): string
    {
        return $this->location;
    }

    public function period(): DateRange
    {
        return $this->period;
    }

    public function startsIn(int $year): bool
    {
        return (int) $this->period->start()->format('Y') === $year;
    }

    /**
     * @return list<Expense>
     */
    public function expenses(): array
    {
        return array_values($this->expenses->toArray());
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
