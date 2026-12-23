<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Reference\Domain\ReferenceSubject;

final class ProductReferenceSubject
{
    private const string UNCATEGORIZED_CODE = 'PRD';
    private const string NAMELESS_CODE = 'X';

    public static function of(?Category $category, string $name, \DateTimeImmutable $createdAt): ReferenceSubject
    {
        return ReferenceSubject::named($createdAt, $category?->code() ?? self::UNCATEGORIZED_CODE, Abbreviation::of($name, self::NAMELESS_CODE));
    }
}
