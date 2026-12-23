<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design\Domain;

use App\Design\Domain\Design;
use App\Design\Domain\DesignRemoval;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\Exception\DesignHasProducts;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DesignRemovalTest extends TestCase
{
    public function testADesignWithProductsIsKept(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $design->adopt(TestCategory::get(), new Ulid(), 'Forêt', ['' => 450], new \DateTimeImmutable('2026-01-01'));
        $designs = $this->createMock(DesignRepository::class);
        $designs->expects(self::never())->method('remove');

        $this->expectException(DesignHasProducts::class);

        (new DesignRemoval($designs))->remove($design);
    }

    public function testADesignWithoutProductsIsRemoved(): void
    {
        $design = Design::start(TestWorkspace::get(), 'Forêt', TestMoment::get());
        $designs = $this->createMock(DesignRepository::class);
        $designs->expects(self::once())->method('remove')->with($design);

        (new DesignRemoval($designs))->remove($design);
    }
}
