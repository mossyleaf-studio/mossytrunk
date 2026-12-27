<?php

declare(strict_types=1);

namespace App\Reference\Application;

use App\Reference\Domain\ReferencedItems;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Domain\ReferenceSubject;
use App\Shared\Application\ForgottenWithRefusal;

final class ReferenceGenerator implements ForgottenWithRefusal
{
    /** @var array<string, list<string>> */
    private array $issued = [];

    public function __construct(
        private readonly ReferenceFormatRepository $formats,
        private readonly ReferenceBook $book,
    ) {
    }

    public function next(ReferenceKind $kind, ReferenceSubject $subject): string
    {
        $reference = $this->formats->of($kind)->issue($subject, self::used($this->book->of($kind), $this->issued[$kind->value] ?? []));
        $this->issued[$kind->value][] = $reference;

        return $reference;
    }

    public function suggestion(ReferenceKind $kind, ReferenceSubject $subject): string
    {
        return $this->formats->shown($kind)->suggest($subject, self::used($this->book->of($kind)));
    }

    public function reset(): void
    {
        $this->issued = [];
    }

    /**
     * @param list<string> $issued
     *
     * @return \Closure(string): bool
     */
    private static function used(ReferencedItems $items, array $issued = []): \Closure
    {
        $start = null;
        $references = [];

        return static function (string $candidate) use ($items, $issued, &$start, &$references): bool {
            if (null === $start || !str_starts_with($candidate, $start)) {
                $start = $candidate;
                $references = [...$items->referencesStartingWith($candidate), ...$issued];
            }

            return \in_array($candidate, $references, true);
        };
    }
}
