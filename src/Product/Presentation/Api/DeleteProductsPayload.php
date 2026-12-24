<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Product\Application\DeleteProducts\DeleteProducts;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DeleteProductsPayload
{
    /**
     * @param list<string> $productIds
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'products.selectAtLeastOne')]
        #[BoundedList(Limit::SELECTION, [new Assert\All([new Assert\Ulid()])])]
        public array $productIds = [],
    ) {
    }

    public function toCommand(): DeleteProducts
    {
        return new DeleteProducts($this->productIds);
    }
}
