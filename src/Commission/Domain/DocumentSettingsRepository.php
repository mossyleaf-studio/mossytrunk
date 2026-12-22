<?php

declare(strict_types=1);

namespace App\Commission\Domain;

interface DocumentSettingsRepository
{
    public function current(): ?DocumentSettings;

    public function add(DocumentSettings $settings): void;
}
