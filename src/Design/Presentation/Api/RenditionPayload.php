<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\AdjustRendition\AdjustRendition;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RenditionPayload
{
    /**
     * @param array<string, ?int> $formatPrices
     */
    public function __construct(
        #[Assert\NotBlank(message: 'product.name.required')]
        #[Assert\Length(max: 255)]
        public string $productName = '',
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\NotBlank(message: 'sellingPrice.required'), new Assert\All([new Assert\NotNull(message: 'sellingPrice.required'), new Assert\Type('int'), new Assert\PositiveOrZero(message: 'sellingPrice.negative'), new Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')])])]
        public array $formatPrices = [],
    ) {
    }

    public function toCommand(string $designId, string $renditionId): AdjustRendition
    {
        return new AdjustRendition($designId, $renditionId, $this->productName, array_filter($this->formatPrices, is_int(...)));
    }
}
