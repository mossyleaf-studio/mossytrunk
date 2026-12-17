<?php

declare(strict_types=1);

namespace App\Reference\Domain;

interface ReferenceFormatRepository
{
    public function of(ReferenceKind $kind): ReferenceFormat;

    public function shown(ReferenceKind $kind): ReferenceFormat;

    public function add(ReferenceFormat $format): void;
}
