<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Domain;

use App\Commission\Application\GenerateDocument\DocumentIssuer;
use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\CommissionRemoval;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerKind;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentRequirements;
use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\Exception\InvalidFirstInvoiceNumber;
use App\Commission\Domain\Exception\InvalidPaymentDays;
use App\Commission\Domain\Exception\InvoicedCommissionNotDeletable;
use App\Commission\Domain\Exception\InvoiceNumberingStarted;
use App\Commission\Domain\Exception\IssuedInvoiceImmutable;
use App\Commission\Domain\Exception\MissingDocumentDetail;
use App\Commission\Domain\Exception\PaidInvoiceNotReplaceable;
use App\Commission\Domain\IssuedNumber;
use App\Commission\Domain\SellerDetails;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\Money;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class DocumentRulesTest extends TestCase
{
    public function testInvoicesFollowTheFirstNumberAndQuotesHaveTheirOwnSeries(): void
    {
        $settings = DocumentSettings::of(Workspace::create('Atelier', new \DateTimeImmutable()));
        $settings->define(new SellerDetails(), 120);

        self::assertSame(1, $settings->takeNumber(DocumentKind::Quote));
        self::assertSame(120, $settings->takeNumber(DocumentKind::Invoice));
        self::assertSame(121, $settings->takeNumber(DocumentKind::Invoice));
        self::assertSame(2, $settings->takeNumber(DocumentKind::Quote));
    }

    public function testTheFirstNumberIsFixedOnceAnInvoiceIsIssued(): void
    {
        $settings = DocumentSettings::of(Workspace::create('Atelier', new \DateTimeImmutable()));
        $settings->takeNumber(DocumentKind::Invoice);

        $this->expectException(InvoiceNumberingStarted::class);

        $settings->define(new SellerDetails(), 5);
    }

    public function testAnIssuedInvoiceIsNeverReplaced(): void
    {
        $invoice = CommissionDocument::generate(self::commission(), DocumentKind::Invoice, '%PDF-1.7', new IssuedNumber(1, new \DateTimeImmutable()));

        $this->expectException(IssuedInvoiceImmutable::class);

        $invoice->replace('%PDF-1.7 other');
    }

    public function testACommissionWithAnIssuedInvoiceIsNotDeleted(): void
    {
        $commission = self::commission();
        $documents = $this->createStub(CommissionDocumentRepository::class);
        $documents->method('issuedInvoices')->willReturn([CommissionDocument::generate($commission, DocumentKind::Invoice, '%PDF-1.7', new IssuedNumber(1, new \DateTimeImmutable()))]);

        $this->expectException(InvoicedCommissionNotDeletable::class);

        (new CommissionRemoval($this->createStub(CommissionRepository::class), $documents))->remove($commission);
    }

    public function testThePaidInvoiceIsNotReplaced(): void
    {
        $commission = self::commission();
        $commission->markPaid(new \DateTimeImmutable('2026-01-09'), new \DateTimeImmutable('2026-01-10'));
        $documents = $this->createStub(CommissionDocumentRepository::class);
        $documents->method('issuedInvoices')->willReturn([CommissionDocument::generate($commission, DocumentKind::Invoice, '%PDF-1.7', new IssuedNumber(1, new \DateTimeImmutable()))]);

        $this->expectException(PaidInvoiceNotReplaceable::class);

        (new DocumentIssuer($documents, new MockClock()))->issue($commission, DocumentKind::Invoice, DocumentSettings::of(Workspace::create('Atelier', new \DateTimeImmutable())));
    }

    private static function commission(): Commission
    {
        $workspace = Workspace::create('Atelier', new \DateTimeImmutable());

        return Commission::create($workspace, Customer::create($workspace, CustomerKind::Private, 'Noa'), 'Portrait', new \DateTimeImmutable('2026-01-01'), null, [new CommissionItem('Portrait', 1, Money::cents(100))]);
    }

    public function testTheFirstNumberStartsAtOne(): void
    {
        $this->expectException(InvalidFirstInvoiceNumber::class);

        DocumentSettings::of(Workspace::create('Atelier', new \DateTimeImmutable()))->define(new SellerDetails(), 0);
    }

    public function testThePaymentDelayIsBounded(): void
    {
        $this->expectException(InvalidPaymentDays::class);

        new SellerDetails(paymentDays: 366);
    }

    #[TestWith(['entrepreneur_mention', 'Lou Martin', '1 rue', '12345678900012', 'TVA', 'comptant', '12 %', 'FR1'])]
    #[TestWith(['seller_address', 'Lou EI', null, '12345678900012', 'TVA', 'comptant', '12 %', 'FR1'])]
    #[TestWith(['seller_siret', 'Lou EI', '1 rue', null, 'TVA', 'comptant', '12 %', 'FR1'])]
    #[TestWith(['vat_mention', 'Lou Entrepreneur individuel', '1 rue', '12345678900012', null, 'comptant', '12 %', 'FR1'])]
    #[TestWith(['payment_terms', 'Lou EI', '1 rue', '12345678900012', 'TVA', null, '12 %', 'FR1'])]
    #[TestWith(['late_penalty_rate', 'Lou EI', '1 rue', '12345678900012', 'TVA', 'comptant', null, 'FR1'])]
    #[TestWith(['customer_vat_number', 'Lou EI', '1 rue', '12345678900012', 'TVA', 'comptant', '12 %', null])]
    public function testAMissingDetailIsNamed(string $detail, string $name, ?string $address, ?string $siret, ?string $vat, ?string $terms, ?string $rate, ?string $customerVat): void
    {
        $customer = Customer::create(Workspace::create('Atelier', new \DateTimeImmutable()), CustomerKind::Business, 'Librairie', new ContactDetails(), new BillingAddress('1 rue', '59000', 'Lille'), new BusinessDetails(null, '98765432100019', $customerVat));

        try {
            DocumentRequirements::check(DocumentKind::Invoice, new SellerDetails($name, $address, $siret, $vat, $terms, 30, $rate), $customer);
            self::fail('A detail was expected to be missing.');
        } catch (MissingDocumentDetail $missing) {
            self::assertSame(['detail' => $detail], $missing->parameters());
        }
    }
}
