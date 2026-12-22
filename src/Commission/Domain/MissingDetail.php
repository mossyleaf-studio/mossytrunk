<?php

declare(strict_types=1);

namespace App\Commission\Domain;

enum MissingDetail: string
{
    case SellerName = 'seller_name';
    case EntrepreneurMention = 'entrepreneur_mention';
    case SellerAddress = 'seller_address';
    case SellerSiret = 'seller_siret';
    case VatMention = 'vat_mention';
    case PaymentTerms = 'payment_terms';
    case LatePenaltyRate = 'late_penalty_rate';
    case CustomerAddress = 'customer_address';
    case CustomerSiret = 'customer_siret';
    case CustomerVatNumber = 'customer_vat_number';
}
