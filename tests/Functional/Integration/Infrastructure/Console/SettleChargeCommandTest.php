<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Infrastructure\Console;

use App\Identity\Domain\Language;
use App\Identity\Domain\User;
use App\Integration\Application\CompleteAuthorization\CompleteAuthorizationHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Integration\Infrastructure\Console\SettleChargeCommand;
use App\Order\Domain\Order;
use App\Order\Domain\OrderLine;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Shared\Domain\AppliedDiscount;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Translation\LocaleSwitcher;

final class SettleChargeCommandTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private BufferedOutput $output;

    private User $member;

    protected function setUp(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('en');
        $this->member = self::actAsMemberOf('Atelier');
        $types = self::getContainer()->get(CreateProductTypeHandler::class);
        self::createProduct('Mousse', 400, 60, typeId: (string) $types('Sticker')->id());
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'etsy', ['keystring' => 'keystring123', 'shared_secret' => 'shared-secret']);
        self::getContainer()->get(CompleteAuthorizationHandler::class)('etsy', 'code', 'verifier', 'https://app.test/settings/etsy/callback');
        $this->output = new BufferedOutput();
    }

    public function testAnOrderRecordedBelowWhatTheServiceChargedIsCorrectedOnceAndADryRunWritesNothing(): void
    {
        $this->importAndRaiseTheChargeTo(450);
        $reference = $this->order()->reference();

        self::assertSame(Command::SUCCESS, $this->settle($reference, dryRun: true));
        self::assertStringContainsString('recorded 8.00, charged 9.00', $this->output->fetch());
        self::assertSame([800, 0], [$this->order()->figures()->total()->amount(), $this->order()->figures()->discountTotal()->amount()]);

        self::assertSame(Command::SUCCESS, $this->settle($reference));
        $order = $this->order();
        self::assertSame([900, -100], [$order->figures()->total()->amount(), $order->figures()->discountTotal()->amount()]);
        self::assertSame(-100, array_sum(array_map(static fn (OrderLine $line): int => $line->discount()->amount(), $order->lines())));
        self::assertStringContainsString('is corrected: recorded 8.00, charged 9.00', $this->output->fetch());

        self::assertSame(Command::SUCCESS, $this->settle($reference));
        self::assertStringContainsString('already matches', $this->output->fetch());
        self::assertSame([900, -100], [$this->order()->figures()->total()->amount(), $this->order()->figures()->discountTotal()->amount()]);
    }

    public function testTheDiscountIsLabelledInTheLanguageOfTheMember(): void
    {
        $this->member->speak(Language::French);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->importAndRaiseTheChargeTo(450);
        self::assertSame(Command::SUCCESS, $this->settle($this->order()->reference()));

        self::assertSame(['Remise Etsy'], array_map(static fn (AppliedDiscount $discount): string => $discount->label, $this->order()->appliedDiscounts()));
    }

    public function testAnOrderRecordedAboveWhatTheServiceChargedGetsAPositiveDiscount(): void
    {
        $this->importAndRaiseTheChargeTo(350);

        self::assertSame(Command::SUCCESS, $this->settle($this->order()->reference()));

        self::assertSame([700, 100], [$this->order()->figures()->total()->amount(), $this->order()->figures()->discountTotal()->amount()]);
    }

    public function testRefusesWhatItCannotSettle(): void
    {
        $this->importAndRaiseTheChargeTo(400);
        $reference = $this->order()->reference();

        self::assertSame(Command::FAILURE, $this->settle('CMD-UNKNOWN'));
        self::assertSame(Command::INVALID, $this->settle($reference, 'Nowhere'));

        $this->order()->refund(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get(FakeEtsyGateway::class)->willReturn([ExternalSales::etsy('S1', new \DateTimeImmutable('2030-01-01T10:00:00Z'), [ExternalSales::listing('1500000001', 'Sticker Mousse', 450, 2)])]);
        self::assertSame(Command::FAILURE, $this->settle($reference));
        self::assertStringContainsString('remboursée', $this->output->fetch());
    }

    public function testTheOrderIsSettledAsItIsInTheDatabaseWhenTheWriteStarts(): void
    {
        $this->importAndRaiseTheChargeTo(450);
        $order = $this->order();
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE "order" SET status = ?', ['refunded']);

        self::assertSame(Command::FAILURE, $this->settle($order->reference()));
        self::assertStringContainsString('remboursée', $this->output->fetch());
        self::assertSame(0, $this->order()->figures()->discountTotal()->amount());
    }

    public function testTheLinesAreSettledAsTheyAreInTheDatabaseWhenTheWriteStarts(): void
    {
        $this->importAndRaiseTheChargeTo(450);
        $order = $this->order();
        self::assertCount(1, $order->lines());
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE order_line SET quantity = 3');

        self::assertSame(Command::SUCCESS, $this->settle($order->reference()));
        self::assertSame(1200, $this->order()->figures()->subtotal()->amount());
    }

    private function importAndRaiseTheChargeTo(int $unitPrice): void
    {
        $gateway = self::getContainer()->get(FakeEtsyGateway::class);
        $receipt = static fn (int $price): array => ExternalSales::etsy('S1', new \DateTimeImmutable('2030-01-01T10:00:00Z'), [ExternalSales::listing('1500000001', 'Sticker Mousse', $price, 2)]);
        $gateway->willReturn([$receipt(400)]);
        self::getContainer()->get(ImportSalesHandler::class)('etsy');
        $gateway->willReturn([$receipt($unitPrice)]);
    }

    private function order(): Order
    {
        $entities = self::getContainer()->get(EntityManagerInterface::class);
        $entities->clear();
        $order = $entities->getRepository(Order::class)->findOneBy(['source' => 'etsy']);
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }

    private function settle(string $reference, string $workspace = 'Atelier', bool $dryRun = false): int
    {
        return self::getContainer()->get(SettleChargeCommand::class)(new SymfonyStyle(new ArrayInput([]), $this->output), $reference, $workspace, $dryRun);
    }
}
