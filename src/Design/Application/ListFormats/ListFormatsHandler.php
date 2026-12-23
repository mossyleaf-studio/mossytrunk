<?php

declare(strict_types=1);

namespace App\Design\Application\ListFormats;

use App\Design\Application\FormatView;
use App\Design\Domain\FormatRepository;

final readonly class ListFormatsHandler
{
    public function __construct(
        private FormatRepository $formats,
    ) {
    }

    /**
     * @return list<FormatView>
     */
    public function __invoke(): array
    {
        return array_map(FormatView::of(...), $this->formats->all());
    }
}
