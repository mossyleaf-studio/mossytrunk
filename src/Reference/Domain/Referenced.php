<?php

declare(strict_types=1);

namespace App\Reference\Domain;

use App\Shared\Domain\Reference;

interface Referenced
{
    public function reference(): string;

    public function referenceSubject(): ReferenceSubject;

    public function changeReference(Reference $reference): void;
}
