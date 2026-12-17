<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\ItemKey;
use Symfony\Component\Uid\Ulid;

final readonly class Takings
{
    /**
     * @param list<Taking> $all
     */
    private function __construct(private array $all)
    {
    }

    public static function at(Ulid $takenWith, int $quantity, ?ItemKey $item = null): self
    {
        return new self([new Taking($takenWith, $quantity, null, $item)]);
    }

    public function plus(self $other): self
    {
        $merged = [];
        foreach ([...$this->all, ...$other->all] as $taking) {
            $identity = \sprintf('%s|%s', $taking->takenWith, $taking->item?->signature());
            $merged[$identity] = new Taking($taking->takenWith, ($merged[$identity]->quantity ?? 0) + $taking->quantity, $merged[$identity]->countedFrom ?? $taking->countedFrom, $taking->item);
        }
        ksort($merged);

        return new self(array_values($merged));
    }

    public static function of(Taking $taking): self
    {
        return new self([$taking]);
    }

    /**
     * @param callable(Ulid): bool $uncounted
     */
    public function countedFrom(callable $uncounted, Ulid $moment): self
    {
        return new self(array_map(
            static fn (Taking $taking): Taking => $uncounted($taking->countedSince()) ? new Taking($taking->takenWith, $taking->quantity, $moment, $taking->item) : $taking,
            $this->all,
        ));
    }

    /**
     * @return list<Taking>
     */
    public function newestFirst(): array
    {
        return array_reverse($this->all);
    }

    public function quantity(): int
    {
        return array_sum(array_map(static fn (Taking $taking): int => $taking->quantity, $this->all));
    }

    /**
     * @return list<Taking>
     */
    public function entries(): array
    {
        return $this->all;
    }
}
