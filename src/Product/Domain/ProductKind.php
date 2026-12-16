<?php

declare(strict_types=1);

namespace App\Product\Domain;

enum ProductKind: string
{
    case Article = 'article';
    case Supply = 'supply';
}
