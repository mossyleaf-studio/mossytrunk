<?php

declare(strict_types=1);

namespace App\Purchasing\Presentation\Api;

use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\UpdateSupplier\UpdateSupplier;
use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SupplierPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'supplier.name.required')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\Length(max: 255)]
        public ?string $contact = null,
        public ?string $notes = null,
        #[Assert\LessThanOrEqual(Limit::DAYS, message: 'count.tooLarge')]
        public ?int $leadDays = null,
    ) {
    }

    public function toCreate(): CreateSupplier
    {
        return new CreateSupplier($this->name, $this->contact, $this->notes, $this->leadDays);
    }

    public function toUpdate(string $supplierId): UpdateSupplier
    {
        return new UpdateSupplier($supplierId, $this->name, $this->contact, $this->notes, $this->leadDays);
    }
}
