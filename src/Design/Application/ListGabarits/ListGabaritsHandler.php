<?php

declare(strict_types=1);

namespace App\Design\Application\ListGabarits;

use App\Design\Application\GabaritView;
use App\Design\Domain\GabaritRepository;

final readonly class ListGabaritsHandler
{
    public function __construct(
        private GabaritRepository $gabarits,
    ) {
    }

    /**
     * @return list<GabaritView>
     */
    public function __invoke(): array
    {
        return array_map(GabaritView::of(...), $this->gabarits->all());
    }
}
