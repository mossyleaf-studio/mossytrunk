<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

use App\Commission\Domain\DocumentKind;

final class Placeholders
{
    public const string LINE_ANCHOR = 'line.name';
    public const array LINES = ['line.name', 'line.quantity', 'line.unitPrice', 'line.total'];
    public const array VALUES = [
        'seller.name', 'seller.address', 'seller.siret', 'seller.vatMention', 'seller.paymentTerms',
        'customer.name', 'customer.address', 'customer.identifiers', 'customer.siret', 'customer.vatNumber',
        'document.title', 'document.number', 'document.date',
        'commission.title', 'commission.date',
        'total',
        'payment.date', 'payment.latePenalties',
        'invoice.replaces',
    ];

    private const array ALWAYS_ON_AN_INVOICE = [
        'document.number', 'document.date', 'invoice.replaces',
        'customer.name', 'customer.address',
        'commission.date', 'line.quantity', 'line.unitPrice', 'total',
        'payment.date', 'payment.latePenalties',
    ];

    /**
     * @param list<string> $variables
     *
     * @return list<string>
     */
    public static function missingFrom(DocumentKind $kind, array $variables): array
    {
        $required = [self::LINE_ANCHOR];
        if (DocumentKind::Invoice === $kind) {
            $required = [...$required, ...self::ALWAYS_ON_AN_INVOICE];
            if ([] !== array_diff(['customer.siret', 'customer.vatNumber'], $variables)) {
                $required[] = 'customer.identifiers';
            }
        }

        return array_values(array_diff($required, $variables));
    }
}
