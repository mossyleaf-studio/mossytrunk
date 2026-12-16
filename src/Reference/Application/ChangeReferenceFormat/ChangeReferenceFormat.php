<?php

declare(strict_types=1);

namespace App\Reference\Application\ChangeReferenceFormat;

use App\Reference\Domain\ReferenceKind;

final readonly class ChangeReferenceFormat
{
    public function __construct(
        public ReferenceKind $kind,
        public string $template,
        public bool $applyToExisting,
    ) {
    }
}
