<?php

declare(strict_types=1);

namespace App\Tests\Unit\Purchasing\Application;

use App\Purchasing\Application\SupplierAvailability;
use App\Purchasing\Domain\Exception\SupplierAlreadyExists;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierRepository;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class SupplierAvailabilityTest extends TestCase
{
    public function testASupplierNameIsTakenByAnotherSupplierOnly(): void
    {
        $supplier = Supplier::create(TestWorkspace::get(), 'Imprimerie du Lac');
        $suppliers = self::createStub(SupplierRepository::class);
        $suppliers->method('findByName')->willReturn($supplier);
        $availability = new SupplierAvailability($suppliers);
        $availability->assertNameFree('Imprimerie du Lac', $supplier);

        $this->expectExceptionObject(new SupplierAlreadyExists('Imprimerie du Lac'));

        $availability->assertNameFree('imprimerie du lac');
    }
}
