<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Application;

use App\Design\Application\FormatAvailability;
use App\Design\Domain\Exception\FormatAlreadyExists;
use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;
use App\Shared\Domain\Money;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class FormatAvailabilityTest extends TestCase
{
    public function testAFormatNameIsTakenByAnotherFormatOnly(): void
    {
        $format = Format::create(TestWorkspace::get(), 'Carte', TestCategory::get(), Money::zero());
        $formats = self::createStub(FormatRepository::class);
        $formats->method('findByName')->willReturn($format);
        $availability = new FormatAvailability($formats);
        $availability->assertNameFree('Carte', $format);

        $this->expectExceptionObject(new FormatAlreadyExists('Carte'));

        $availability->assertNameFree('carte');
    }
}
