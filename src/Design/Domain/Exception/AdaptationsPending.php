<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class AdaptationsPending extends InvalidDesign
{
    public function __construct(string $rendition, int $count)
    {
        parent::__construct('design.adjustments_pending', ['name' => $rendition, 'count' => $count]);
    }
}
