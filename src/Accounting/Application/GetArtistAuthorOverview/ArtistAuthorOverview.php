<?php

declare(strict_types=1);

namespace App\Accounting\Application\GetArtistAuthorOverview;

final readonly class ArtistAuthorOverview
{
    /**
     * @param list<ArtistAuthorYearView> $years
     */
    public function __construct(
        public array $years,
    ) {
    }
}
