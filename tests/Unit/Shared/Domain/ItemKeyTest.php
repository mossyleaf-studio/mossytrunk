<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\ItemKey;
use Doctrine\ORM\Mapping\Column;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ItemKeyTest extends TestCase
{
    public function testSameProductAndVariantAreEqual(): void
    {
        $product = new Ulid();

        self::assertTrue((new ItemKey($product, 'A4'))->equals(new ItemKey($product, 'A4')));
        self::assertTrue((new ItemKey($product, null))->equals(new ItemKey($product, null)));
    }

    public function testVariantsDifferingByCaseOrSpacesAreEqual(): void
    {
        $product = new Ulid();

        self::assertTrue((new ItemKey($product, 'Rouge'))->equals(new ItemKey($product, ' rouge ')));
    }

    public function testOtherVariantOrProductIsDifferent(): void
    {
        $product = new Ulid();

        self::assertFalse((new ItemKey($product, 'A4'))->equals(new ItemKey($product, 'A5')));
        self::assertFalse((new ItemKey($product, 'A4'))->equals(new ItemKey($product, null)));
        self::assertFalse((new ItemKey($product, null))->equals(new ItemKey($product, 'A4')));
        self::assertFalse((new ItemKey($product, 'A4'))->equals(new ItemKey(new Ulid(), 'A4')));
    }

    public function testSignatureIsSharedByEqualKeysOnly(): void
    {
        $product = new Ulid();

        self::assertSame((new ItemKey($product, 'Rouge'))->signature(), (new ItemKey($product, ' rouge'))->signature());
        self::assertSame($product.'|=rouge', (new ItemKey($product, ' Rouge'))->signature());
        self::assertSame($product.'|=écru', (new ItemKey($product, ' Écru'))->signature());
        self::assertSame($product.'|', (new ItemKey($product, null))->signature());
        self::assertNotSame((new ItemKey($product, 'A4'))->signature(), (new ItemKey($product, null))->signature());
        self::assertNotSame((new ItemKey($product, 'A4'))->signature(), (new ItemKey(new Ulid(), 'A4'))->signature());
    }

    public function testOnlyTheVariantIsNullableInTheDatabase(): void
    {
        $nullable = static fn (string $property): bool => (new \ReflectionProperty(ItemKey::class, $property))->getAttributes(Column::class)[0]->newInstance()->nullable;

        self::assertFalse($nullable('productId'));
        self::assertTrue($nullable('variant'));
    }
}
