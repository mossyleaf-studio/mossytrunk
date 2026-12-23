<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class RenditionAlreadyProduced extends InvalidDesign
{
    public function __construct(string $rendition)
    {
        parent::__construct('design.rendition_already_produced', ['name' => $rendition]);
    }
}
