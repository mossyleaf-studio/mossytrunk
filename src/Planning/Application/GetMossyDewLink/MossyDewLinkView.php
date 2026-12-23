<?php

declare(strict_types=1);

namespace App\Planning\Application\GetMossyDewLink;

use App\Planning\Domain\MossyDewLink;

final readonly class MossyDewLinkView
{
    private function __construct(
        public bool $linked,
        public ?string $projectId,
        public ?string $syncedAt,
        public ?string $error,
    ) {
    }

    public static function of(?MossyDewLink $link): self
    {
        return new self(null !== $link, $link?->projectId(), $link?->syncedAt()?->format(\DATE_ATOM), $link?->failure()?->value);
    }
}
