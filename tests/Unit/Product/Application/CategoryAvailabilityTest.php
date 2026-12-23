<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Product\Application\CategoryAvailability;
use App\Product\Domain\Category;
use App\Product\Domain\CategoryRepository;
use App\Product\Domain\Exception\CategoryAlreadyExists;
use App\Product\Domain\Exception\CategoryCodeAlreadyUsed;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class CategoryAvailabilityTest extends TestCase
{
    public function testACategoryNameIsTakenByAnotherCategoryOnly(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $categories = self::createStub(CategoryRepository::class);
        $categories->method('findByName')->willReturn($print);
        $availability = new CategoryAvailability($categories);
        $availability->assertNameFree('Print', $print);

        $this->expectExceptionObject(new CategoryAlreadyExists('print'));

        $availability->assertNameFree(' print ');
    }

    public function testACategoryCodeIsTakenByAnotherCategoryOnly(): void
    {
        $print = Category::create(TestWorkspace::get(), 'Print', 'PRI');
        $categories = self::createStub(CategoryRepository::class);
        $categories->method('codeExists')->willReturn(true);
        $availability = new CategoryAvailability($categories);
        $availability->assertCodeFree('PRI', $print);

        $this->expectExceptionObject(new CategoryCodeAlreadyUsed('PRI'));

        $availability->assertCodeFree('PRI');
    }
}
