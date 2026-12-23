<?php

declare(strict_types=1);

namespace App\Discount\Application;

final readonly class TargetDefinition
{
    public const string PRODUCT = 'product';
    public const string CATEGORY = 'category';
    public const string FORMAT = 'format';

    public function __construct(
        public string $kind,
        public string $targetId,
        public ?string $variant = null,
        public ?string $collectionId = null,
    ) {
    }
}
