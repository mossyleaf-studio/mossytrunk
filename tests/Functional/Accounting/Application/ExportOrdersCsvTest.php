<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting\Application;

use App\Accounting\Application\ExportOrders\ExportOrdersHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\ExternalSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

final class ExportOrdersCsvTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testTheCsvOfAMixedPeriodIsExactlyThisText(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('fr');
        self::actAsMemberOf();
        $categories = self::getContainer()->get(CreateCategoryHandler::class);
        $sticker = self::createProduct('Mousse', 400, 60, categoryId: (string) $categories('Sticker')->id(), reference: 'WEB-STICKER');
        $print = self::createProduct('Forêt', 1_800, 300, ['A4', 'A3'], (string) $categories('Print')->id(), reference: 'WEB-PRINT');
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon; "Mousse"', 'Lille', new \DateTimeImmutable('2030-02-04'), new \DateTimeImmutable('2030-02-05')));
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']);
        self::getContainer()->get(ImportSalesHandler::class)('website');
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-02-04 10:30', new \DateTimeZone('Europe/Paris')), [new RequestedLine($sticker, null, 3), new RequestedLine($print, 'A3', 1)]));

        $csv = self::getContainer()->get(ExportOrdersHandler::class)('2030-01-01', '2030-12-31');

        self::assertSame(2, $csv->orderCount);
        self::assertSame(
            "\u{FEFF}Référence;Réf. externes;Date;Heure;Source;Événement;Paiement;Articles;Détail;Sous-total;Remises;Frais de port;Total encaissé;Coût d'achat;Fournitures;Frais du canal;Marge\r\n".
            "CMD-REF;ML-7K2P-9QXA;03/02/2030;10:15;Site web;;Carte;3;2 × Sticker Mousse, 1 × Print Forêt — A4;26,00;0,00;4,50;30,50;4,20;0,00;0,00;26,30\r\n".
            "CMD-REF;;04/02/2030;10:30;Saisie;\"Salon; \"\"Mousse\"\"\";;4;3 × Sticker Mousse, 1 × Print Forêt — A3;30,00;0,00;0,00;30,00;4,80;0,00;0,00;25,20\r\n",
            preg_replace('/CMD-\d{8}-\w{6}/', 'CMD-REF', $csv->content));
    }

    public function testATextASpreadsheetWouldReadAsAFormulaStaysText(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('fr');
        self::actAsMemberOf();
        $product = self::createProduct('=1+1', 400, 1_650);
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('=HYPERLINK("https://example.org","x")', 'Lille', new \DateTimeImmutable('2030-02-04'), new \DateTimeImmutable('2030-02-04')));
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']);
        self::getContainer()->get(FakeWebsiteGateway::class)->willReturn([ExternalSales::website('@SUM(A1)', new \DateTimeImmutable('2030-02-03 09:15 UTC'), [ExternalSales::line('=1+1', Money::cents(500))])]);
        self::getContainer()->get(ImportSalesHandler::class)('website');
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-02-04 10:30', new \DateTimeZone('Europe/Paris')), [new RequestedLine($product, null, 1)]));

        $csv = self::getContainer()->get(ExportOrdersHandler::class)('2030-01-01', '2030-12-31');
        [, $imported, $manual] = explode("\r\n", $csv->content);

        self::assertStringContainsString(";'@SUM(A1);", $imported);
        self::assertStringContainsString(';1 × =1+1;', $imported);
        self::assertStringContainsString(';"\'=HYPERLINK(""https://example.org"",""x"")";', $manual);
        self::assertStringContainsString(';1 × =1+1;4,00;', $manual);
        self::assertStringEndsWith(';-12,50', $manual);
    }
}
