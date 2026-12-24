<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Order\Application\RequestedLine;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class OrderPayload
{
    /**
     * @param list<OrderLinePayload> $lines
     * @param list<string>           $discountRuleIds
     */
    public function __construct(
        #[Assert\NotBlank(message: 'date.required')]
        #[Assert\AtLeastOneOf([new Assert\DateTime('Y-m-d\TH:i'), new Assert\DateTime('Y-m-d\TH:i:s')], message: 'date.invalid', includeInternalMessages: false)]
        public string $placedAt = '',
        #[Assert\Count(min: 1, minMessage: 'products.atLeastOne')]
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $lines = [],
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Ulid()])])]
        public array $discountRuleIds = [],
        #[Assert\Ulid]
        public ?string $channelId = null,
        #[Assert\Ulid]
        public ?string $eventId = null,
        #[Assert\Length(max: 1000, maxMessage: 'note.tooLong')]
        public ?string $note = null,
    ) {
    }

    public function placedAt(): \DateTimeImmutable
    {
        return BusinessTime::at($this->placedAt);
    }

    /**
     * @return list<RequestedLine>
     */
    public function requestedLines(): array
    {
        return array_map(static fn (OrderLinePayload $line): RequestedLine => $line->toRequestedLine(), $this->lines);
    }
}
