<?php

declare(strict_types=1);

namespace App\Product\Application\SuggestTypeCode;

use App\Product\Domain\TypeCodeGenerator;

final readonly class SuggestTypeCodeHandler
{
    public function __construct(private TypeCodeGenerator $codes)
    {
    }

    public function __invoke(string $name): string
    {
        return $this->codes->generate($name);
    }
}
