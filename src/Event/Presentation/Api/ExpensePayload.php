<?php

declare(strict_types=1);

namespace App\Event\Presentation\Api;

use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ExpensePayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'expense.label.required')]
        #[Assert\Length(max: 255)]
        public string $label = '',
        #[Assert\Positive(message: 'expense.amount.positive')]
        #[Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')]
        public int $amount = 0,
        #[Assert\GreaterThanOrEqual(2, message: 'expense.shared_over_events.min')]
        #[Assert\LessThanOrEqual(Limit::DAYS, message: 'count.tooLarge')]
        public ?int $sharedOverEvents = null,
        #[Assert\Date(message: 'date.invalid')]
        public ?string $sharedUntil = null,
    ) {
    }

    public function until(): ?\DateTimeImmutable
    {
        return null === $this->sharedUntil || '' === $this->sharedUntil ? null : BusinessTime::at($this->sharedUntil);
    }
}
