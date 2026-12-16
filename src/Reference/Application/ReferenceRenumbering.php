<?php

declare(strict_types=1);

namespace App\Reference\Application;

use App\Reference\Domain\Referenced;
use App\Reference\Domain\ReferenceFormat;

final readonly class ReferenceRenumbering
{
    public function __construct(private ReferenceBook $book)
    {
    }

    public function renumber(ReferenceFormat $format): ReferenceRenaming
    {
        $format->restartNumbering();

        return new ReferenceRenaming($this->newReferences($format));
    }

    /**
     * @return list<array{Referenced, string}>
     */
    private function newReferences(ReferenceFormat $format): array
    {
        $issued = [];
        $renamed = [];
        foreach ($this->book->of($format->kind())->oldestFirst() as $item) {
            $reference = $format->issue($item->referenceSubject(), static function (string $candidate) use (&$issued): bool {
                return isset($issued[$candidate]);
            });
            $issued[$reference] = true;
            if ($reference !== $item->reference()) {
                $renamed[] = [$item, $reference];
            }
        }

        return $renamed;
    }
}
