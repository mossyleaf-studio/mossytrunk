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
use App\Commission\Domain\Exception\GeneratedDocumentNotReplaceable;
use App\Commission\Domain\Exception\InvalidFirstInvoiceNumber;
use App\Commission\Domain\Exception\InvalidPaymentDays;
use App\Commission\Domain\Exception\InvoicedCommissionNotDeletable;
use App\Commission\Domain\Exception\InvoiceNumberingStarted;
use App\Commission\Domain\Exception\IssueDayAfterNextInvoice;
use App\Commission\Domain\Exception\IssueDayBeforeLastInvoice;
use App\Commission\Domain\Exception\IssueDayInTheFuture;
use App\Commission\Domain\Exception\MissingDocumentDetail;
use App\Commission\Domain\Exception\PaidInvoiceNotReplaceable;
use App\Commission\Domain\IssuedNumber;
use App\Commission\Domain\SellerDetails;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\BusinessTime;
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
        self::assertSame(5, $settings->takeNumber(DocumentKind::Quote, 4));
    }

    public function testTheFirstNumberIsFixedOnceAnInvoiceIsIssued(): void
    {
        $settings = DocumentSettings::of(Workspace::create('Atelier', new \DateTimeImmutable()));
        $settings->takeNumber(DocumentKind::Invoice);

        $this->expectException(InvoiceNumberingStarted::class);

        $settings->define(new SellerDetails(), 5);
    }

    #[TestWith([DocumentKind::Quote])]
    #[TestWith([DocumentKind::Invoice])]
    public function testAGeneratedDocumentIsNeverReplacedByAFile(DocumentKind $kind): void
    {
        $document = CommissionDocument::generate(self::commission(), $kind, '%PDF-1.7', new IssuedNumber(1, new \DateTimeImmutable()));

        $this->expectException(GeneratedDocumentNotReplaceable::class);

        $document->replace('%PDF-1.7 other');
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

    #[TestWith([null, '2026-03-10'])]
    #[TestWith(['2026-03-10', '2026-03-10'])]
    #[TestWith(['2026-03-05', '2026-03-05'])]
    public function testAnInvoiceIsDatedTodayOrTheChosenDayFromTheLastInvoiceOn(?string $chosen, string $day): void
    {
        self::assertSame($day, $this->issuedOn(DocumentKind::Invoice, $chosen)->format('Y-m-d'));
    }

    public function testAnInvoiceIsNotDatedInTheFuture(): void
    {
        $this->expectException(IssueDayInTheFuture::class);

        $this->issuedOn(DocumentKind::Invoice, '2026-03-11');
    }

    public function testAnInvoiceIsNotDatedBeforeTheLastOne(): void
    {
        $this->expectExceptionObject(new IssueDayBeforeLastInvoice(BusinessTime::at('2026-03-05')));

        $this->issuedOn(DocumentKind::Invoice, '2026-03-04');
    }

    public function testAQuoteDoesNotFollowTheDatesOfTheInvoices(): void
    {
        self::assertSame('2026-03-04', $this->issuedOn(DocumentKind::Quote, '2026-03-04')->format('Y-m-d'));
    }

    public function testANewQuoteFollowsTheHighestQuoteOfTheWorkspace(): void
    {
        self::assertSame(5, $this->quoteNumber(null));
    }

    public function testAQuoteGeneratedAgainKeepsItsNumber(): void
    {
        self::assertSame(2, $this->quoteNumber(CommissionDocument::generate(self::commission(), DocumentKind::Quote, '%PDF-1.7', new IssuedNumber(2, new \DateTimeImmutable()))));
    }

    #[TestWith([null, '2026-03-05'])]
    #[TestWith(['2026-03-03', '2026-03-03'])]
    #[TestWith(['2026-03-07', '2026-03-07'])]
    public function testARegeneratedInvoiceKeepsItsNumberAndTakesADayBetweenItsNeighbours(?string $chosen, string $day): void
    {
        $issued = $this->reissued($chosen);

        self::assertSame([6, $day, 5], [$issued->number, $issued->on->format('Y-m-d'), $issued->replaces]);
    }

    public function testARegeneratedInvoiceIsNotDatedBeforeThePreviousOne(): void
    {
        $this->expectExceptionObject(new IssueDayBeforeLastInvoice(BusinessTime::at('2026-03-03')));

        $this->reissued('2026-03-02');
    }

    public function testARegeneratedInvoiceIsNotDatedAfterTheNextOne(): void
    {
        $this->expectExceptionObject(new IssueDayAfterNextInvoice(BusinessTime::at('2026-03-07')));

        $this->reissued('2026-03-08');
    }

    private function quoteNumber(?CommissionDocument $current): int
    {
        $documents = $this->createStub(CommissionDocumentRepository::class);
        $documents->method('find')->willReturn($current);
        $documents->method('highestQuoteNumber')->willReturn(4);

        return (new DocumentIssuer($documents, new MockClock()))
            ->issue(self::commission(), DocumentKind::Quote, DocumentSettings::of(Workspace::create('Atelier', new \DateTimeImmutable())))
            ->number;
    }

    private function reissued(?string $chosen): IssuedNumber
    {
        $documents = $this->createStub(CommissionDocumentRepository::class);
        $documents->method('lastInvoiceDay')->willReturnCallback(static fn (?int $before): \DateTimeImmutable => BusinessTime::at(6 === $before ? '2026-03-03' : '2026-03-07'));
        $documents->method('nextInvoiceDay')->willReturn(BusinessTime::at('2026-03-07'));
        $invoice = CommissionDocument::generate(self::commission(), DocumentKind::Invoice, '%PDF-1.7', new IssuedNumber(6, new \DateTimeImmutable('2026-03-05'), 5));

        return (new DocumentIssuer($documents, new MockClock('2026-03-10')))->reissue($invoice, null === $chosen ? null : BusinessTime::at($chosen));
    }

    private function issuedOn(DocumentKind $kind, ?string $chosen): \DateTimeImmutable
    {
        $documents = $this->createStub(CommissionDocumentRepository::class);
        $documents->method('lastInvoiceDay')->willReturn(BusinessTime::at('2026-03-05'));

        return (new DocumentIssuer($documents, new MockClock('2026-03-09 23:30:00 UTC')))
            ->issue(self::commission(), $kind, DocumentSettings::of(Workspace::create('Atelier', new \DateTimeImmutable())), null === $chosen ? null : BusinessTime::at($chosen))
            ->on;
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
