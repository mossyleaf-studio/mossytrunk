<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Commission\Application\CreateCommission\CreateCommission;
use App\Commission\Application\CreateCommission\CreateCommissionHandler;
use App\Commission\Application\CreateCustomer\CreateCustomer;
use App\Commission\Application\CreateCustomer\CreateCustomerHandler;
use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\CustomerKind;
use App\Shared\Domain\Money;

trait CreatesCommissions
{
    private static function createCustomer(): string
    {
        return (string) self::getContainer()->get(CreateCustomerHandler::class)(new CreateCustomer(CustomerKind::Private, 'Camille Roux', new ContactDetails(), new BillingAddress(), new BusinessDetails()))->id();
    }

    private static function createCommission(string $customer, string $title, int $cents, string $date): string
    {
        return (string) self::getContainer()->get(CreateCommissionHandler::class)(new CreateCommission($customer, $title, new \DateTimeImmutable($date), null, [new CommissionItem($title, 1, Money::cents($cents))]))->id();
    }
}
