<?php

declare(strict_types=1);

namespace App\Commission\Application\ListCustomers;

use App\Commission\Application\CustomerView;
use App\Commission\Domain\CustomerRepository;

final readonly class ListCustomersHandler
{
    public function __construct(private CustomerRepository $customers)
    {
    }

    /**
     * @return list<CustomerView>
     */
    public function __invoke(): array
    {
        return array_map(CustomerView::of(...), $this->customers->all());
    }
}
