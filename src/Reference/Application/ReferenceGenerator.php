<?php

declare(strict_types=1);

namespace App\Reference\Application;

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
        $items = $this->book->of($kind);
        $reference = $this->formats->of($kind)->issue(
            $subject,
            fn (string $candidate): bool => isset($this->issued[$kind->value][$candidate]) || $items->holds($candidate),
        );
        $this->issued[$kind->value][$reference] = true;

        return $reference;
    }

    public function suggestion(ReferenceKind $kind, ReferenceSubject $subject): string
    {
        $items = $this->book->of($kind);

        return $this->formats->shown($kind)->suggest($subject, fn (string $candidate): bool => $items->holds($candidate));
    }

    public function reset(): void
    {
        $this->issued = [];
    }
}
