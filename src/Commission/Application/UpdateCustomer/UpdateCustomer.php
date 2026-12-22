<?php

declare(strict_types=1);

namespace App\Commission\Application\UpdateCustomer;

use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\CustomerKind;

final readonly class UpdateCustomer
{
    public function __construct(
        public string $customerId,
        public CustomerKind $kind,
        public string $name,
        public ContactDetails $contact,
        public BillingAddress $address,
        public BusinessDetails $business,
    ) {
    }
}
