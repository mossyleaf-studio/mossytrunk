<?php

declare(strict_types=1);

namespace App\Reference\Domain;

interface ReferencedItems
{
    public function kind(): ReferenceKind;

    /**
     * @return list<string>
     */
    public function referencesStartingWith(string $start): array;

    public function count(): int;

    /**
     * @return list<Referenced>
     */
    public function oldestFirst(): array;
}
