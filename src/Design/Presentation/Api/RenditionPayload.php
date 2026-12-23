<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\AdjustRendition\AdjustRendition;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RenditionPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'product.name.required')]
        #[Assert\Length(max: 255)]
        public string $productName = '',
        #[Assert\NotNull(message: 'sellingPrice.required')]
        #[Assert\PositiveOrZero(message: 'sellingPrice.negative')]
        public ?int $sellingPrice = null,
    ) {
    }

    public function toCommand(string $designId, string $renditionId): AdjustRendition
    {
        return new AdjustRendition($designId, $renditionId, $this->productName, (int) $this->sellingPrice);
    }
}
