<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Domain;

use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerKind;
use App\Commission\Domain\Exception\EmptyCustomerName;
use App\Commission\Domain\Exception\InvalidSiret;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CustomerTest extends TestCase
{
    public function testOnlyTheNameIsRequired(): void
    {
        $customer = Customer::create(TestWorkspace::get(), CustomerKind::Private, '  Camille Roux ', new ContactDetails('  ', ''), new BillingAddress(city: ' Lyon '));

        self::assertSame('Camille Roux', $customer->name());
        self::assertNull($customer->contact()->email());
        self::assertNull($customer->contact()->phone());
        self::assertSame('Lyon', $customer->address()->city());
        self::assertNull($customer->address()->street());
    }

    public function testABlankNameIsRefused(): void
    {
        $this->expectException(EmptyCustomerName::class);

        Customer::create(TestWorkspace::get(), CustomerKind::Business, '   ');
    }

    public function testSpacesTypedInASiretAreAccepted(): void
    {
        self::assertSame('12345678900012', (new BusinessDetails(siret: " 123 456\u{00a0}789\u{202f}00012 "))->siret());
    }

    #[DataProvider('wrongSirets')]
    public function testASiretThatIsNotFourteenDigitsIsRefused(string $siret): void
    {
        $this->expectException(InvalidSiret::class);

        new BusinessDetails(siret: $siret);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongSirets(): iterable
    {
        yield '13 digits' => ['1234567890001'];
        yield '15 digits' => ['123456789000123'];
        yield 'a letter' => ['1234567890001A'];
    }

    public function testAPrivatePersonKeepsNoBusinessDetails(): void
    {
        $business = new BusinessDetails('Alex', '12345678900012', 'FR00123456789');
        $customer = Customer::create(TestWorkspace::get(), CustomerKind::Business, 'Maison Lune', business: $business);
        self::assertSame('Alex', $customer->business()->contactName());
        self::assertSame('FR00123456789', $customer->business()->vatNumber());

        $customer->describe(CustomerKind::Private, 'Maison Lune', new ContactDetails(), new BillingAddress(), $business);

        self::assertNull($customer->business()->contactName());
        self::assertNull($customer->business()->siret());
        self::assertNull($customer->business()->vatNumber());
    }
}
