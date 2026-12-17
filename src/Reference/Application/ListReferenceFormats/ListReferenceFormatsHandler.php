<?php

declare(strict_types=1);

namespace App\Reference\Application\ListReferenceFormats;

use App\Reference\Application\ReferenceBook;
use App\Reference\Application\ReferenceExample;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Domain\ReferenceToken;

final readonly class ListReferenceFormatsHandler
{
    public function __construct(
        private ReferenceFormatRepository $formats,
        private ReferenceBook $book,
        private ReferenceExample $example,
    ) {
    }

    /**
     * @return list<ReferenceFormatView>
     */
    public function __invoke(): array
    {
        return array_map(function (ReferenceKind $kind): ReferenceFormatView {
            $format = $this->formats->shown($kind);

            return new ReferenceFormatView(
                $kind->value,
                $format->template()->value,
                $kind->defaultTemplate(),
                array_map(static fn (ReferenceToken $token): string => $token->value, $kind->tokens()),
                $this->example->of($format->template(), $format->nextNumber()),
                $this->book->of($kind)->count(),
            );
        }, ReferenceKind::cases());
    }
}
