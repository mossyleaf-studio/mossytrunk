<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CreateCommission\CreateCommission;
use App\Commission\Application\UpdateCommission\UpdateCommission;
use App\Commission\Domain\CommissionItem;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CommissionPayload
{
    /**
     * @param list<CommissionLinePayload> $lines
     */
    public function __construct(
        #[Assert\NotBlank(message: 'commission.customer.required')]
        #[Assert\Ulid(message: 'commission.customer.invalid')]
        public string $customerId = '',
        #[Assert\NotBlank(message: 'commission.title.required', normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public string $title = '',
        #[Assert\NotBlank(message: 'date.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $date = '',
        #[Assert\Length(max: 2000)]
        public ?string $note = null,
        #[Assert\Count(min: 1, minMessage: 'commission.lines.atLeastOne')]
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $lines = [],
    ) {
    }

    public function toCreate(): CreateCommission
    {
        return new CreateCommission($this->customerId, $this->title, BusinessTime::at($this->date), $this->note, $this->items());
    }

    public function toUpdate(string $commissionId): UpdateCommission
    {
        return new UpdateCommission($commissionId, $this->customerId, $this->title, BusinessTime::at($this->date), $this->note, $this->items());
    }

    /**
     * @return list<CommissionItem>
     */
    private function items(): array
    {
        return array_map(static fn (CommissionLinePayload $line): CommissionItem => $line->toItem(), $this->lines);
    }
}
