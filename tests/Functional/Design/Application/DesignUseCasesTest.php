<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Application;

use App\Design\Application\AdjustDeclination\AdjustDeclination;
use App\Design\Application\AdjustDeclination\AdjustDeclinationHandler;
use App\Design\Application\AttachProductToDesign\AttachProductToDesignHandler;
use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Design\Application\CreateGabarit\CreateGabarit;
use App\Design\Application\CreateGabarit\CreateGabaritHandler;
use App\Design\Application\DeclineDesign\DeclineDesignHandler;
use App\Design\Application\DeleteGabarit\DeleteGabaritHandler;
use App\Design\Application\DesignProduct\DesignProductHandler;
use App\Design\Application\DesignView;
use App\Design\Application\GetDesign\GetDesignHandler;
use App\Design\Application\ListDesigns\ListDesignsHandler;
use App\Design\Application\TickAdaptation\TickAdaptationHandler;
use App\Design\Application\UpdateGabarit\UpdateGabarit;
use App\Design\Application\UpdateGabarit\UpdateGabaritHandler;
use App\Design\Application\ValidateCollection\ValidateCollectionHandler;
use App\Design\Application\ValidateDesign\ValidateDesignHandler;
use App\Design\Application\WithdrawDeclination\WithdrawDeclinationHandler;
use App\Design\Application\WorkOnCollection\WorkOnCollectionHandler;
use App\Design\Application\WorkOnDesign\WorkOnDesignHandler;
use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\Exception\AdaptationsPending;
use App\Design\Domain\Exception\GabaritInUse;
use App\Design\Domain\Exception\ProductAlreadyDesigned;
use App\Design\Domain\GabaritRepository;
use App\Identity\Domain\User;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Domain\ProductTypeRepository;
use App\Shared\Domain\Exception\NotFound;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class DesignUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;
    private User $member;
    private string $print;
    private string $sticker;

    protected function setUp(): void
    {
        $this->member = self::actAsMemberOf();
        $types = self::getContainer()->get(CreateProductTypeHandler::class);
        $createGabarit = self::getContainer()->get(CreateGabaritHandler::class);
        $this->print = (string) $createGabarit(new CreateGabarit('Tirage 15×15', (string) $types('Print')->id(), 1_200, [], ['Recadrage carré']))->id();
        $this->sticker = (string) $createGabarit(new CreateGabarit('Sticker brillant', (string) $types('Sticker')->id(), 400, ['5 cm', '8 cm']))->id();
    }

    public function testValidatingADesignCreatesOneProductPerDeclination(): void
    {
        $designId = $this->design('Forêt');
        $design = $this->view($designId);
        $print = $design->declinations[0];
        self::getContainer()->get(TickAdaptationHandler::class)($designId, $print['id'], 'Recadrage carré', true);
        self::getContainer()->get(AdjustDeclinationHandler::class)(new AdjustDeclination($designId, $design->declinations[1]['id'], 'Forêt', 450, ['8 cm']));

        self::assertSame(2, self::getContainer()->get(ValidateDesignHandler::class)($designId));
        $this->clear();

        $design = $this->view($designId);
        self::assertSame('validated', $design->status);
        self::assertNotNull($design->declinations[0]['productId']);
        $products = self::getContainer()->get(ListProductsHandler::class)();
        $sticker = array_values(array_filter($products, static fn (ProductView $product): bool => 'Sticker Forêt' === $product->displayName))[0];
        self::assertSame(450, $sticker->sellingPrice);
        self::assertSame(['8 cm'], $sticker->variants);
        self::assertSame('STI-FOR', $sticker->reference);
        self::assertContains('Print Forêt', array_map(static fn (ProductView $product): string => $product->displayName, $products));
    }

    public function testADesignWithPendingAdaptationsIsNotValidated(): void
    {
        $designId = $this->design('Forêt');

        try {
            self::getContainer()->get(ValidateDesignHandler::class)($designId);
            self::fail('Validation should have been refused.');
        } catch (AdaptationsPending) {
        }
        $this->clear();

        self::assertSame('in_progress', $this->view($designId)->status);
        self::assertSame([], self::getContainer()->get(ListProductsHandler::class)());
    }

    public function testACollectionValidatesItsDesignsTogether(): void
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)('Sous-bois', 'Automne');
        $fern = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Fougère', $collectionId, null, [$this->sticker]));
        $moss = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Mousse', $collectionId, null, [$this->sticker]));

        self::assertSame(2, self::getContainer()->get(ValidateCollectionHandler::class)($collectionId));
        $this->clear();

        $board = self::getContainer()->get(ListDesignsHandler::class)();
        self::assertTrue($board->collections[0]['validated']);
        self::assertSame('validated', $this->view($fern)->status);
        self::assertSame('validated', $this->view($moss)->status);
    }

    public function testDesignsAndCollectionsCanBeMarkedAsWorkInProgress(): void
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)('Sous-bois', null);
        $designId = $this->design('Forêt');

        self::getContainer()->get(WorkOnDesignHandler::class)($designId, false);
        self::getContainer()->get(WorkOnCollectionHandler::class)($collectionId, false);
        $this->clear();

        $board = self::getContainer()->get(ListDesignsHandler::class)();
        self::assertFalse($board->standalone[0]->current);
        self::assertFalse($board->collections[0]['current']);
    }

    public function testAnExistingProductGetsItsDesignThenANewDeclination(): void
    {
        $productId = self::createProduct('Héron', 400, 60, ['5 cm']);
        $designProduct = self::getContainer()->get(DesignProductHandler::class);

        $designId = (string) $designProduct($productId, $this->sticker);
        $this->clear();

        self::assertSame(['id' => $designId, 'name' => 'Héron'], self::getContainer()->get(GetProductHandler::class)($productId)->design);
        self::assertSame('validated', $this->view($designId)->status);

        self::getContainer()->get(DeclineDesignHandler::class)($designId, $this->print);
        $print = $this->view($designId)->declinations[1];
        self::getContainer()->get(TickAdaptationHandler::class)($designId, $print['id'], 'Recadrage carré', true);
        self::assertSame(1, self::getContainer()->get(ValidateDesignHandler::class)($designId));
        $this->clear();

        self::assertContains('Print Héron', array_map(static fn (ProductView $product): string => $product->displayName, self::getContainer()->get(ListProductsHandler::class)()));
        $this->expectException(ProductAlreadyDesigned::class);
        $designProduct($productId, $this->print);
    }

    public function testWithdrawingTheLastPendingDeclinationValidatesTheDesign(): void
    {
        $productId = self::createProduct('Héron', 400, 60, ['5 cm']);
        $designId = (string) self::getContainer()->get(DesignProductHandler::class)($productId, $this->sticker);
        $declinationId = (string) self::getContainer()->get(DeclineDesignHandler::class)($designId, $this->print);

        self::getContainer()->get(WithdrawDeclinationHandler::class)($designId, $declinationId);
        $this->clear();

        $design = $this->view($designId);
        self::assertSame('validated', $design->status);
        self::assertFalse($design->current);
        self::assertNotNull($design->validatedAt);
    }

    public function testAnExistingProductJoinsAnExistingDesign(): void
    {
        $productId = self::createProduct('Héron', 1_200, 300);
        $designId = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Mousse', null, null, [$this->sticker]));
        $attach = self::getContainer()->get(AttachProductToDesignHandler::class);

        self::assertSame($designId, (string) $attach($productId, $designId, $this->print));
        $this->clear();

        self::assertSame(['id' => $designId, 'name' => 'Mousse'], self::getContainer()->get(GetProductHandler::class)($productId)->design);
        self::assertCount(2, $this->view($designId)->declinations);
        $this->expectException(ProductAlreadyDesigned::class);
        $attach($productId, $designId, $this->sticker);
    }

    public function testTheProductListShowsTheCollectionOfEachProductDesign(): void
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)('Sous-bois', null);
        $heron = self::createProduct('Héron', 400, 60, ['5 cm']);
        $aigrette = self::createProduct('Aigrette', 400, 60, ['5 cm']);
        $loutre = self::createProduct('Loutre', 400, 60, ['5 cm']);
        self::getContainer()->get(DesignProductHandler::class)($heron, $this->sticker, $collectionId);
        self::getContainer()->get(DesignProductHandler::class)($aigrette, $this->sticker, $collectionId);
        self::getContainer()->get(DesignProductHandler::class)($loutre, $this->sticker);
        $this->clear();

        $collections = [];
        foreach (self::getContainer()->get(ListProductsHandler::class)() as $product) {
            $collections[$product->name] = [$product->collectionId, $product->collectionName];
        }

        self::assertSame([$collectionId, 'Sous-bois'], $collections['Héron']);
        self::assertSame([$collectionId, 'Sous-bois'], $collections['Aigrette']);
        self::assertSame([null, null], $collections['Loutre']);
    }

    public function testTheVariantsOfGabaritsAndDeclinationsAreOfferedOnTheirType(): void
    {
        $gabarit = self::getContainer()->get(GabaritRepository::class)->get(Ulid::fromString($this->sticker));
        $type = $gabarit->type();
        $designId = $this->design('Forêt');
        $declination = $this->view($designId)->declinations[1]['id'];

        self::getContainer()->get(AdjustDeclinationHandler::class)(new AdjustDeclination($designId, $declination, 'Forêt', 450, ['8 CM', '12 cm']));
        $this->clear();
        self::assertSame(['5 cm', '8 cm', '12 cm'], self::getContainer()->get(ProductTypeRepository::class)->get($type->id())->variants());

        self::getContainer()->get(UpdateGabaritHandler::class)(new UpdateGabarit($this->sticker, 'Sticker brillant', (string) $type->id(), 400, ['5 cm', '20 cm']));
        $this->clear();
        self::assertSame(['5 cm', '8 cm', '12 cm', '20 cm'], self::getContainer()->get(ProductTypeRepository::class)->get($type->id())->variants());
    }

    public function testDesignsBelongToTheWorkspace(): void
    {
        $designId = $this->design('Forêt');

        self::actAsMemberOf('Autre atelier');

        $this->expectException(NotFound::class);
        $this->view($designId);
    }

    public function testTheCollectionsOfProductsAreOnlyThoseOfTheWorkspace(): void
    {
        self::actAsMemberOf('Autre atelier');
        $type = (string) self::getContainer()->get(CreateProductTypeHandler::class)('Sticker')->id();
        $elsewhere = (string) Ulid::fromString(self::createProduct('Ailleurs', 400, typeId: $type, reference: 'ELSEWHERE-STICKER'));
        $gabarit = (string) self::getContainer()->get(CreateGabaritHandler::class)(new CreateGabarit('Sticker 5 cm', $type, 400, [], []))->id();
        self::getContainer()->get(DesignProductHandler::class)($elsewhere, $gabarit, (string) self::getContainer()->get(CreateCollectionHandler::class)('Ailleurs', null));
        self::assertArrayHasKey($elsewhere, self::getContainer()->get(DesignCollectionRepository::class)->byProduct());
        self::actAs($this->member);

        self::assertArrayNotHasKey($elsewhere, self::getContainer()->get(DesignCollectionRepository::class)->byProduct());
    }

    public function testAGabaritADesignIsDeclinedOnCannotBeDeleted(): void
    {
        $this->design('Forêt');

        $this->expectExceptionObject(new GabaritInUse('Tirage 15×15', 1));

        self::getContainer()->get(DeleteGabaritHandler::class)($this->print);
    }

    private function design(string $name): string
    {
        return (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign($name, null, null, [$this->print, $this->sticker]));
    }

    private function view(string $designId): DesignView
    {
        return self::getContainer()->get(GetDesignHandler::class)($designId);
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
