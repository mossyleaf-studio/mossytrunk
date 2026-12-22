<?php

declare(strict_types=1);

namespace App\Commission\Application;

use App\Commission\Domain\Customer;

final readonly class CustomerView
{
    /**
     * @param array{email: ?string, phone: ?string}                                      $contact
     * @param array{street: ?string, postcode: ?string, city: ?string, country: ?string} $address
     * @param array{contactName: ?string, siret: ?string, vatNumber: ?string}            $business
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $name,
        public array $contact,
        public array $address,
        public array $business,
    ) {
    }

    public static function of(Customer $customer): self
    {
        $contact = $customer->contact();
        $address = $customer->address();
        $business = $customer->business();

        return new self(
            (string) $customer->id(),
            $customer->kind()->value,
            $customer->name(),
            ['email' => $contact->email(), 'phone' => $contact->phone()],
            ['street' => $address->street(), 'postcode' => $address->postcode(), 'city' => $address->city(), 'country' => $address->country()],
            ['contactName' => $business->contactName(), 'siret' => $business->siret(), 'vatNumber' => $business->vatNumber()],
        );
    }
}
