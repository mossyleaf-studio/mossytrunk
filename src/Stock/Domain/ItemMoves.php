<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\ItemKey;
use Symfony\Component\Uid\Ulid;

final readonly class ItemMoves
{
    /**
     * @param list<ItemMove> $all
     */
    public function __construct(private array $all = [])
    {
    }

    public function from(ItemKey $item, Ulid $moment): self
    {
        return new self([...$this->all, new ItemMove($item, $moment)]);
    }

    public function itemAt(Ulid $moment, ItemKey $current): ItemKey
    {
        $next = array_find($this->all, static fn (ItemMove $move): bool => $moment->compare($move->at) < 0);

        return null === $next ? $current : $next->from;
    }

    /**
     * @return list<ItemMove>
     */
    public function entries(): array
    {
        return $this->all;
    }
}
