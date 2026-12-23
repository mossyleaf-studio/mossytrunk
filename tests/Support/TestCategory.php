<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Product\Domain\Category;

final class TestCategory
{
    private static ?Category $miscellaneous = null;

    public static function get(): Category
    {
        if (null === self::$miscellaneous) {
            self::$miscellaneous = Category::create(TestWorkspace::get(), 'Divers', 'DIV');
            self::$miscellaneous->prefixNames(false);
        }

        return self::$miscellaneous;
    }
}
