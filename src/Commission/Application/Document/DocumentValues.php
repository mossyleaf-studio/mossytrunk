<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\DocumentKind;
use App\Shared\Application\Translator;
use App\Shared\Domain\Money;

final readonly class DocumentValues
{
    public function __construct(private Translator $translator)
    {
    }

    /**
     * @return array<string, string>
     */
    public function of(DocumentData $data): array
    {
        $seller = $data->seller;
        $invoice = DocumentKind::Invoice === $data->kind;

        return [
            'seller.name' => $seller->name() ?? '',
            'seller.address' => $seller->address() ?? '',
            'seller.siret' => $seller->siret() ?? '',
            'seller.vatMention' => $seller->vatMention() ?? '',
            'seller.paymentTerms' => $seller->paymentTerms() ?? '',
            ...$this->customer($data),
            'document.title' => $this->translator->trans('commission.document.'.$data->kind->value),
            'document.number' => DocumentFormat::number($data->issued->number),
            'document.date' => DocumentFormat::date($data->issued->on),
            'commission.title' => $data->title,
            'commission.date' => DocumentFormat::date($data->saleDate),
            'total' => DocumentFormat::money(Money::sum(array_map(static fn (LineData $line): Money => $line->total, $data->lines))),
            'payment.date' => DocumentFormat::date($data->dueOn),
            'payment.latePenalties' => $invoice && null !== $data->business ? $this->translator->trans('commission.pdf.late_penalties', ['rate' => $seller->latePenaltyRate() ?? '']) : '',
            'invoice.replaces' => null === $data->issued->replaces ? '' : $this->translator->trans('commission.pdf.replaces', ['number' => DocumentFormat::number($data->issued->replaces)]),
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    public function lines(DocumentData $data): array
    {
        return array_map(static fn (LineData $line): array => [
            'line.name' => $line->name,
            'line.details' => DocumentFormat::bullets($line->details),
            'line.quantity' => (string) $line->quantity,
            'line.unitPrice' => DocumentFormat::money($line->unitPrice),
            'line.total' => DocumentFormat::money($line->total),
        ], $data->lines);
    }

    /**
     * @return array<string, string>
     */
    private function customer(DocumentData $data): array
    {
        $business = $data->business;

        return [
            'customer.name' => $data->customerName,
            'customer.address' => self::address($data->customerAddress),
            'customer.contactName' => $business?->contactName() ?? $data->customerName,
            'customer.contactDetails' => implode("\n", array_filter([$data->customerContact->email(), $data->customerContact->phone()])),
            'customer.siret' => $business?->siret() ?? '',
            'customer.vatNumber' => $business?->vatNumber() ?? '',
            'customer.identifiers' => null === $business ? '' : $this->identifiers($business),
        ];
    }

    private function identifiers(BusinessDetails $business): string
    {
        return implode("\n", array_filter([
            null === $business->siret() ? null : $this->translator->trans('commission.pdf.siret', ['siret' => $business->siret()]),
            null === $business->vatNumber() ? null : $this->translator->trans('commission.pdf.vat_number', ['number' => $business->vatNumber()]),
        ]));
    }

    private static function address(BillingAddress $address): string
    {
        return implode("\n", array_filter([
            $address->street(),
            trim($address->postcode().' '.$address->city()),
            $address->country(),
        ]));
    }
}
