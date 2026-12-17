<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\DesignHasProducts;

final readonly class DesignRemoval
{
    public function __construct(private DesignRepository $designs)
    {
    }

    public function remove(Design $design): void
    {
        if ($design->hasProducts()) {
            throw new DesignHasProducts($design->name());
        }

        $this->designs->remove($design);
    }
}
