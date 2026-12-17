<?php

declare(strict_types=1);

namespace App\Reference\Application\PreviewReferenceFormat;

use App\Reference\Application\ReferenceExample;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Reference\Domain\ReferenceKind;
use App\Reference\Domain\ReferenceTemplate;

final readonly class PreviewReferenceFormatHandler
{
    public function __construct(
        private ReferenceFormatRepository $formats,
        private ReferenceExample $example,
    ) {
    }

    public function __invoke(ReferenceKind $kind, string $template): string
    {
        return $this->example->of(ReferenceTemplate::of($kind, $template), $this->formats->shown($kind)->nextNumber());
    }
}
