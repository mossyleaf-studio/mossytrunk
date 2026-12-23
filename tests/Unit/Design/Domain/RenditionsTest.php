<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
use App\Design\Domain\Rendition;
use App\Design\Domain\Renditions;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

final class RenditionsTest extends TestCase
{
    public function testNoRenditionIsNeverComplete(): void
    {
        self::assertFalse(Renditions::of(new ArrayCollection())->isComplete());
    }

    public function testAPendingRenditionKeepsTheSetIncomplete(): void
    {
        $renditions = Renditions::of(new ArrayCollection([$this->rendition()]));

        self::assertFalse($renditions->isComplete());
        self::assertFalse($renditions->hasProducts());
    }

    private function rendition(): Rendition
    {
        return new Rendition(Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get()), TestCategory::get(), TestMoment::get());
    }
}
