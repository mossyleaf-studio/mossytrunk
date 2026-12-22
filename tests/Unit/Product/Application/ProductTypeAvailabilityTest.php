<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Application;

use App\Product\Application\ProductTypeAvailability;
use App\Product\Domain\Exception\TypeAlreadyExists;
use App\Product\Domain\Exception\TypeCodeAlreadyUsed;
use App\Product\Domain\ProductType;
use App\Product\Domain\ProductTypeRepository;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ProductTypeAvailabilityTest extends TestCase
{
    public function testATypeNameIsTakenByAnotherTypeOnly(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $types = self::createStub(ProductTypeRepository::class);
        $types->method('findByName')->willReturn($print);
        $availability = new ProductTypeAvailability($types);
        $availability->assertNameFree('Print', $print);

        $this->expectExceptionObject(new TypeAlreadyExists('print'));

        $availability->assertNameFree(' print ');
    }

    public function testATypeCodeIsTakenByAnotherTypeOnly(): void
    {
        $print = ProductType::create(TestWorkspace::get(), 'Print', 'PRI');
        $types = self::createStub(ProductTypeRepository::class);
        $types->method('codeExists')->willReturn(true);
        $availability = new ProductTypeAvailability($types);
        $availability->assertCodeFree('PRI', $print);

        $this->expectExceptionObject(new TypeCodeAlreadyUsed('PRI'));

        $availability->assertCodeFree('PRI');
    }
}
