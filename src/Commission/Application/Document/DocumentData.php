<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\IssuedNumber;
use App\Commission\Domain\SellerDetails;

final readonly class DocumentData
{
    /**
     * @param list<LineData> $lines
     */
    public function __construct(
        public DocumentKind $kind,
        public IssuedNumber $issued,
        public \DateTimeImmutable $dueOn,
        public SellerDetails $seller,
        public string $customerName,
        public BillingAddress $customerAddress,
        public ContactDetails $customerContact,
        public ?BusinessDetails $business,
        public string $title,
        public \DateTimeImmutable $saleDate,
        public array $lines,
    ) {
    }
}
