<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Domain\SellerDetails;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DocumentSettingsPayload
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $sellerName = null,
        #[Assert\Length(max: 1000)]
        public ?string $sellerAddress = null,
        #[Assert\Length(max: 20)]
        public ?string $sellerSiret = null,
        #[Assert\Length(max: 1000)]
        public ?string $vatMention = null,
        #[Assert\Length(max: 1000)]
        public ?string $paymentTerms = null,
        public int $paymentDays = SellerDetails::DEFAULT_PAYMENT_DAYS,
        #[Assert\Length(max: 255)]
        public ?string $latePenaltyRate = null,
        #[Assert\LessThanOrEqual(999_999_999)]
        public int $firstInvoiceNumber = 1,
    ) {
    }

    public function seller(): SellerDetails
    {
        return new SellerDetails($this->sellerName, $this->sellerAddress, $this->sellerSiret, $this->vatMention, $this->paymentTerms, $this->paymentDays, $this->latePenaltyRate);
    }
}
