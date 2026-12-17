<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\Connectors;
use App\Shared\Application\Translator;

final readonly class ReportedFeeLabel
{
    public function __construct(
        private Connectors $connectors,
        private Translator $translator,
    ) {
    }

    public function of(string $service): string
    {
        return $this->translator->trans('import.fee', ['service' => $this->connectors->labelOf($service)]);
    }
}
