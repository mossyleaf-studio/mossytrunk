<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\MissingDocumentDetail;

final readonly class DocumentRequirements
{
    private const string ENTREPRENEUR = '/\b(EI|[Ee]ntrepreneur(e|euse)? [Ii]ndividuel(le)?)\b/u';

    public static function check(DocumentKind $kind, SellerDetails $seller, Customer $customer): void
    {
        $missing = [
            ...self::sellerMissing($seller),
            ...self::customerMissing($customer),
            ...DocumentKind::Invoice === $kind ? self::invoiceMissing($seller, $customer) : [],
        ];
        if ([] !== $missing) {
            throw new MissingDocumentDetail($missing[0]);
        }
    }

    /**
     * @return list<MissingDetail>
     */
    private static function sellerMissing(SellerDetails $seller): array
    {
        return self::missing([
            [MissingDetail::SellerName, null !== $seller->name()],
            [MissingDetail::EntrepreneurMention, 1 === preg_match(self::ENTREPRENEUR, $seller->name() ?? '')],
            [MissingDetail::SellerAddress, null !== $seller->address()],
            [MissingDetail::SellerSiret, null !== $seller->siret()],
        ]);
    }

    /**
     * @return list<MissingDetail>
     */
    private static function customerMissing(Customer $customer): array
    {
        $address = $customer->address();

        return self::missing([
            [MissingDetail::CustomerAddress, null !== $address->street() && null !== $address->postcode() && null !== $address->city()],
        ]);
    }

    /**
     * @return list<MissingDetail>
     */
    private static function invoiceMissing(SellerDetails $seller, Customer $customer): array
    {
        $business = CustomerKind::Business === $customer->kind();

        return self::missing([
            [MissingDetail::VatMention, null !== $seller->vatMention()],
            [MissingDetail::PaymentTerms, null !== $seller->paymentTerms()],
            [MissingDetail::LatePenaltyRate, !$business || null !== $seller->latePenaltyRate()],
            [MissingDetail::CustomerSiret, !$business || null !== $customer->business()->siret()],
            [MissingDetail::CustomerVatNumber, !$business || null !== $customer->business()->vatNumber()],
        ]);
    }

    /**
     * @param list<array{MissingDetail, bool}> $checks
     *
     * @return list<MissingDetail>
     */
    private static function missing(array $checks): array
    {
        return array_values(array_map(static fn (array $check): MissingDetail => $check[0], array_filter($checks, static fn (array $check): bool => !$check[1])));
    }
}
