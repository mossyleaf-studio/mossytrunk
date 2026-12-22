<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Application;

use App\Design\Application\GabaritAvailability;
use App\Design\Domain\Exception\GabaritAlreadyExists;
use App\Design\Domain\Gabarit;
use App\Design\Domain\GabaritRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class GabaritAvailabilityTest extends TestCase
{
    public function testAGabaritNameIsTakenByAnotherGabaritOnly(): void
    {
        $gabarit = Gabarit::create(TestWorkspace::get(), 'Carte', TestProductType::get(), Money::zero());
        $gabarits = self::createStub(GabaritRepository::class);
        $gabarits->method('findByName')->willReturn($gabarit);
        $availability = new GabaritAvailability($gabarits);
        $availability->assertNameFree('Carte', $gabarit);

        $this->expectExceptionObject(new GabaritAlreadyExists('Carte'));

        $availability->assertNameFree('carte');
    }
}
