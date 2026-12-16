<?php

declare(strict_types=1);

namespace App\Integration\Application;

enum LinePrices
{
    case MayBeDiscounted;
    case Listed;
}
