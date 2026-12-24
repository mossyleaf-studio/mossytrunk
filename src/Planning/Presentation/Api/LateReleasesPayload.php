<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;

final readonly class LateReleasesPayload
{
    /**
     * @param list<LateReleasePayload> $releases
     */
    public function __construct(
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $releases = [],
    ) {
    }

    /**
     * @return array<string, ?string> the choice by release id
     */
    public function choices(): array
    {
        $choices = [];
        foreach ($this->releases as $release) {
            $choices[$release->id] = $release->choice;
        }

        return $choices;
    }
}
