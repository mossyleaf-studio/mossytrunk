<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Shared\Application\Translator;

final readonly class ImportDiscountLabel
{
    public function __construct(
        private Connectors $connectors,
        private Translator $translator,
    ) {
    }

    public function of(string $source): string
    {
        return $this->translator->trans('import.discount', ['service' => $this->connectors->labelOf($source)]);
    }
}
