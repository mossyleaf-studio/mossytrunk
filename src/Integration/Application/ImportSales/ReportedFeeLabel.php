<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\Connectors;
use App\Shared\Application\Translator;
use App\Shared\Domain\CostLabel;

final readonly class ReportedFeeLabel
{
    public function __construct(
        private Connectors $connectors,
        private Translator $translator,
    ) {
    }

    public function of(string $service): CostLabel
    {
        return CostLabel::of($this->translator->trans('import.fee', ['service' => $this->connectors->labelOf($service)]));
    }
}
