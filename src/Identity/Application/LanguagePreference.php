<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\Language;

interface LanguagePreference
{
    public function ofSignedInUser(): ?Language;
}
