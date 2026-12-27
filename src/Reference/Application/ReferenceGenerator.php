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
    /** @var array<string, array<string, true>> */
    private array $issued = [];

    public function __construct(
        private readonly ReferenceFormatRepository $formats,
        private readonly ReferenceBook $book,
    ) {
    }

    public function next(ReferenceKind $kind, ReferenceSubject $subject): string
    {
        $used = self::used($this->book->of($kind));
        $reference = $this->formats->of($kind)->issue(
            $subject,
            fn (string $candidate): bool => $used($candidate) || isset($this->issued[$kind->value][$candidate]),
        );
        $this->issued[$kind->value][$reference] = true;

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
     * @return \Closure(string): bool
     */
    private static function used(ReferencedItems $items): \Closure
    {
        $start = null;
        $references = [];

        return static function (string $candidate) use ($items, &$start, &$references): bool {
            if (null === $start || !str_starts_with($candidate, $start)) {
                $start = $candidate;
                $references = $items->referencesStartingWith($candidate);
            }

            return \in_array($candidate, $references, true);
        };
    }
}
