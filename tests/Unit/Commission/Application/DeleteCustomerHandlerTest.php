<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Application;

use App\Commission\Application\DeleteCustomer\DeleteCustomerHandler;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerKind;
use App\Commission\Domain\CustomerRepository;
use App\Commission\Domain\Exception\CustomerHasCommissions;
use App\Shared\Application\Transaction;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class DeleteCustomerHandlerTest extends TestCase
{
    public function testACustomerWithACommissionIsKept(): void
    {
        $customer = Customer::create(TestWorkspace::get(), CustomerKind::Private, 'Camille Roux');
        $customers = $this->createMock(CustomerRepository::class);
        $customers->method('get')->willReturn($customer);
        $customers->expects(self::never())->method('remove');
        $commissions = self::createStub(CommissionRepository::class);
        $commissions->method('existsFor')->willReturn(true);

        $this->expectException(CustomerHasCommissions::class);

        (new DeleteCustomerHandler($customers, $commissions, self::createStub(Transaction::class)))((string) $customer->id());
    }
}
