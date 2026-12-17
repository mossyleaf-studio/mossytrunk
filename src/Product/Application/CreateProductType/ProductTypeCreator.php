<?php

declare(strict_types=1);

namespace App\Product\Application\CreateProductType;

use App\Product\Application\ProductTypeAvailability;
use App\Product\Domain\ProductType;
use App\Product\Domain\ProductTypeRepository;
use App\Product\Domain\TypeCode;
use App\Product\Domain\TypeCodeGenerator;
use App\Shared\Application\WorkspaceContext;

final readonly class ProductTypeCreator
{
    public function __construct(
        private ProductTypeRepository $types,
        private ProductTypeAvailability $availability,
        private TypeCodeGenerator $codes,
        private WorkspaceContext $workspace,
    ) {
    }

    /**
     * @param list<string> $variants
     */
    public function create(string $name, ?string $color = null, ?string $code = null, array $variants = [], bool $prefixesNames = true): ProductType
    {
        $this->availability->assertNameFree($name);

        $type = ProductType::create(
            $this->workspace->current(),
            $name,
            $this->codeOf($name, $code),
            $color ?? ProductType::paletteColor(\count($this->types->all())),
        );
        $type->defineVariants($variants);
        $type->prefixNames($prefixesNames);
        $this->types->add($type);

        return $type;
    }

    private function codeOf(string $name, ?string $code): string
    {
        $code = trim($code ?? '');
        if ('' === $code) {
            return $this->codes->generate($name);
        }
        $code = TypeCode::of($code)->value();
        $this->availability->assertCodeFree($code);

        return $code;
    }
}
