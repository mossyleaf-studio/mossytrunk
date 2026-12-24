<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Web;

use App\Identity\Domain\Theme;
use Twig\Attribute\AsTwigFilter;

final class ColorSchemeFilter
{
    #[AsTwigFilter('color_scheme')]
    public function of(Theme $theme): string
    {
        return $theme->isDark() ? 'dark' : 'light';
    }
}
