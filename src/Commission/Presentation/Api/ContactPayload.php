<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Domain\ContactDetails;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ContactPayload
{
    public function __construct(
        #[Assert\Email(message: 'customer.email.invalid', mode: Assert\Email::VALIDATION_MODE_HTML5)]
        #[Assert\Length(max: 255)]
        public ?string $email = null,
        #[Assert\Length(max: 50)]
        public ?string $phone = null,
    ) {
    }

    public function toContact(): ContactDetails
    {
        return new ContactDetails($this->email, $this->phone);
    }
}
