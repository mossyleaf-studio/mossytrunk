<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

final class Placeholders
{
    public const string LINE_ANCHOR = 'line.name';
    public const array LINES = ['line.name', 'line.details', 'line.quantity', 'line.unitPrice', 'line.total'];
    public const array VALUES = [
        'seller.name', 'seller.address', 'seller.siret', 'seller.vatMention', 'seller.paymentTerms',
        'customer.name', 'customer.address', 'customer.contactName', 'customer.contactDetails', 'customer.identifiers', 'customer.siret', 'customer.vatNumber',
        'document.title', 'document.number', 'document.date',
        'commission.title', 'commission.date',
        'total',
        'payment.date', 'payment.latePenalties',
        'invoice.replaces',
    ];
}
