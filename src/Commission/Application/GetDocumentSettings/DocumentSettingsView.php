<?php

declare(strict_types=1);

namespace App\Commission\Application\GetDocumentSettings;

final readonly class DocumentSettingsView
{
    /**
     * @param array{quote: bool, invoice: bool} $templates
     */
    public function __construct(
        public string $sellerName,
        public string $sellerAddress,
        public string $sellerSiret,
        public string $vatMention,
        public string $paymentTerms,
        public int $paymentDays,
        public string $latePenaltyRate,
        public int $firstInvoiceNumber,
        public bool $invoiceIssued,
        public array $templates,
    ) {
    }
}
