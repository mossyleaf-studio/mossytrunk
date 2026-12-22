<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Domain;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerKind;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\Exception\DocumentNotPdf;
use App\Shared\Domain\Money;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CommissionDocumentTest extends TestCase
{
    #[TestWith([''])]
    #[TestWith(['PK zip'])]
    #[TestWith([' %PDF-1.7'])]
    public function testOnlyAPdfContentIsAttached(string $content): void
    {
        $this->expectException(DocumentNotPdf::class);

        CommissionDocument::attach(self::commission(), DocumentKind::Quote, $content);
    }

    public function testAReplacementIsAPdfTooAndKeepsThePreviousContentWhenRefused(): void
    {
        $document = CommissionDocument::attach(self::commission(), DocumentKind::Invoice, '%PDF-1.7 first');
        $document->replace('%PDF-1.7 second');
        self::assertSame('%PDF-1.7 second', $document->content());

        try {
            $document->replace('plain text');
            self::fail('A text file was accepted.');
        } catch (DocumentNotPdf) {
            self::assertSame('%PDF-1.7 second', $document->content());
        }
    }

    private static function commission(): Commission
    {
        $customer = Customer::create(TestWorkspace::get(), CustomerKind::Private, 'Camille Roux');

        return Commission::create(TestWorkspace::get(), $customer, 'Portrait', new \DateTimeImmutable('2026-03-01'), null, [new CommissionItem('Portrait', 1, Money::cents(100))]);
    }
}
