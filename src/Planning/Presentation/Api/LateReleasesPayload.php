<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LateReleasesPayload
{
    /**
     * @param list<LateReleasePayload> $releases
     */
    public function __construct(
        #[Assert\Valid]
        public array $releases = [],
    ) {
    }

    /**
     * @return array<string, ?string> the choice by release id
     */
    public function choices(): array
    {
        return array_column(array_map(static fn (LateReleasePayload $release): array => [$release->id, $release->choice], $this->releases), 1, 0);
    }
}
