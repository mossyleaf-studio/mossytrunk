<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\IssuedNumber;
use App\Commission\Domain\SellerDetails;
use App\Shared\Application\Translator;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

final readonly class SampleDocument
{
    public function __construct(
        private Translator $translator,
        private ClockInterface $clock,
    ) {
    }

    public function of(DocumentKind $kind): DocumentData
    {
        $today = $this->clock->now();
        $text = fn (string $key): string => $this->translator->trans('commission.sample.'.$key);

        return new DocumentData(
            $kind,
            new IssuedNumber(12, $today, DocumentKind::Invoice === $kind ? 11 : null),
            $today->modify('+30 days'),
            new SellerDetails($text('seller_name'), $text('seller_address'), '12345678900012', $text('vat_mention'), $text('payment_terms'), 30, '12 %'),
            $text('customer_name'),
            new BillingAddress('12 rue des Lilas', '59000', 'Lille'),
            new ContactDetails('contact@example.com', '06 12 34 56 78'),
            new BusinessDetails($text('contact_name'), '98765432100019', 'FR12987654321'),
            $text('title'),
            $today,
            [
                new LineData($text('first_line'), $text('first_line_details'), 1, Money::cents(12_000), Money::cents(12_000)),
                new LineData($text('second_line'), null, 2, Money::cents(1_550), Money::cents(3_100)),
            ],
        );
    }
}
