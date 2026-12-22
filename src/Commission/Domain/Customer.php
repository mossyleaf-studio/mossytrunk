<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\EmptyCustomerName;
use App\Identity\Domain\Workspace;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'customer')]
class Customer
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 20, enumType: CustomerKind::class)]
    private CustomerKind $kind;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Embedded(class: ContactDetails::class, columnPrefix: false)]
    private ContactDetails $contact;

    #[ORM\Embedded(class: BillingAddress::class, columnPrefix: 'billing_')]
    private BillingAddress $address;

    #[ORM\Embedded(class: BusinessDetails::class, columnPrefix: false)]
    private BusinessDetails $business;

    private function __construct(Workspace $workspace, CustomerKind $kind, string $name, ContactDetails $contact, BillingAddress $address, BusinessDetails $business)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->describe($kind, $name, $contact, $address, $business);
    }

    public static function create(Workspace $workspace, CustomerKind $kind, string $name, ContactDetails $contact = new ContactDetails(), BillingAddress $address = new BillingAddress(), BusinessDetails $business = new BusinessDetails()): self
    {
        return new self($workspace, $kind, $name, $contact, $address, $business);
    }

    public function describe(CustomerKind $kind, string $name, ContactDetails $contact, BillingAddress $address, BusinessDetails $business): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyCustomerName();
        }

        $this->kind = $kind;
        $this->name = $name;
        $this->contact = $contact;
        $this->address = $address;
        $this->business = CustomerKind::Business === $kind ? $business : new BusinessDetails();
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function kind(): CustomerKind
    {
        return $this->kind;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function contact(): ContactDetails
    {
        return $this->contact;
    }

    public function address(): BillingAddress
    {
        return $this->address;
    }

    public function business(): BusinessDetails
    {
        return $this->business;
    }
}
