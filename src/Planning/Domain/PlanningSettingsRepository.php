<?php

declare(strict_types=1);

namespace App\Planning\Domain;

interface PlanningSettingsRepository
{
    public function current(): ?PlanningSettings;

    public function add(PlanningSettings $settings): void;
}
