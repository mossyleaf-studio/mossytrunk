<?php

declare(strict_types=1);

namespace App\Application\Reference;

use App\Domain\Reference\Referenced;

final readonly class ReferenceRenaming
{
    private const string PROVISIONAL_PREFIX = '~';

    /**
     * @param list<array{Referenced, string}> $renamed
     */
    public function __construct(private array $renamed)
    {
    }

    public function park(): void
    {
        foreach ($this->renamed as [$item]) {
            $item->changeReference(self::PROVISIONAL_PREFIX.bin2hex(random_bytes(12)));
        }
    }

    public function settle(): void
    {
        foreach ($this->renamed as [$item, $reference]) {
            $item->changeReference($reference);
        }
    }

    public function count(): int
    {
        return \count($this->renamed);
    }
}
