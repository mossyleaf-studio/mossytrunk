<?php

declare(strict_types=1);

namespace App\Product\Application\UpdateProductType;

use App\Product\Application\ProductTypeAvailability;
use App\Product\Application\Variants\VariantUsage;
use App\Product\Domain\ProductType;
use App\Product\Domain\ProductTypeRepository;
use App\Product\Domain\TypeCode;
use App\Shared\Application\Transaction;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateProductTypeHandler
{
    public function __construct(
        private ProductTypeRepository $types,
        private ProductTypeAvailability $availability,
        private VariantUsage $usage,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param list<string>|null $variants
     * @param list<string>|null $archivedVariants
     */
    public function __invoke(string $typeId, string $name, string $color, ?string $code = null, ?array $variants = null, ?bool $prefixesNames = null, ?array $archivedVariants = null): void
    {
        $type = $this->types->get(Ulid::fromString($typeId));

        $this->availability->assertNameFree($name, $type);

        $type->rename($name);
        $type->recolor($color);
        if (null !== $code) {
            $this->recode($type, $code);
        }
        if (null !== $variants) {
            $this->redefineVariants($type, $variants);
        }
        if (null !== $prefixesNames) {
            $type->prefixNames($prefixesNames);
        }
        if (null !== $archivedVariants) {
            $type->archiveVariants($archivedVariants);
        }
        $this->transaction->saveChanges();
    }

    /**
     * @param list<string> $variants
     */
    private function redefineVariants(ProductType $type, array $variants): void
    {
        foreach ($type->variants() as $variant) {
            if (null === VariantLabel::find($variants, $variant)) {
                $this->usage->assertUnused($type, $variant);
            }
        }
        $type->defineVariants($variants);
    }

    private function recode(ProductType $type, string $code): void
    {
        $code = TypeCode::of($code)->value();
        $this->availability->assertCodeFree($code, $type);
        $type->recode($code);
    }
}
