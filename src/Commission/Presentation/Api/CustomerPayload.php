<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\CreateCustomer\CreateCustomer;
use App\Commission\Application\UpdateCustomer\UpdateCustomer;
use App\Commission\Domain\CustomerKind;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CustomerPayload
{
    public function __construct(
        #[Assert\Choice(choices: ['private', 'business'], message: 'customer.kind.invalid')]
        public string $kind = '',
        #[Assert\NotBlank(message: 'customer.name.required', normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\Valid]
        public ContactPayload $contact = new ContactPayload(),
        #[Assert\Valid]
        public AddressPayload $address = new AddressPayload(),
        #[Assert\Valid]
        public BusinessPayload $business = new BusinessPayload(),
    ) {
    }

    public function toCreate(): CreateCustomer
    {
        return new CreateCustomer(CustomerKind::from($this->kind), $this->name, $this->contact->toContact(), $this->address->toAddress(), $this->business->toBusiness());
    }

    public function toUpdate(string $customerId): UpdateCustomer
    {
        return new UpdateCustomer($customerId, CustomerKind::from($this->kind), $this->name, $this->contact->toContact(), $this->address->toAddress(), $this->business->toBusiness());
    }
}
