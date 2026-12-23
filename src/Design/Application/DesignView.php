<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Design;
use App\Design\Domain\Rendition;

final readonly class DesignView
{
    /**
     * @param array{id: string, name: string}|null                                                                                                                                                                                                                                                    $collection
     * @param list<array{id: string, format: array{id: string, name: string, categoryId: string, categoryName: string, prefixesNames: bool}, productName: string, displayName: string, sellingPrice: int, adaptations: list<string>, doneAdaptations: list<string>, ready: bool, productId: ?string}> $renditions
     * @param list<string>                                                                                                                                                                                                                                                                            $variants
     * @param list<string>                                                                                                                                                                                                                                                                            $archivedVariants
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $notes,
        public string $status,
        public bool $current,
        public bool $readyToValidate,
        public ?array $collection,
        public ?string $validatedAt,
        public int $adaptationsDone,
        public int $adaptationsTotal,
        public array $renditions,
        public array $variants,
        public array $archivedVariants,
    ) {
    }

    public static function of(Design $design): self
    {
        $renditions = $design->renditions();

        return new self(
            (string) $design->id(),
            $design->name(),
            $design->notes(),
            $design->status()->value,
            $design->isCurrent(),
            $design->isReadyToValidate(),
            null === $design->collection() ? null : ['id' => (string) $design->collection()->id(), 'name' => $design->collection()->name()],
            $design->validatedAt()?->format(\DateTimeInterface::ATOM),
            array_sum(array_map(static fn (Rendition $rendition): int => \count($rendition->adaptations()) - \count($rendition->pendingAdaptations()), $renditions)),
            array_sum(array_map(static fn (Rendition $rendition): int => \count($rendition->adaptations()), $renditions)),
            array_map(static fn (Rendition $rendition): array => [
                'id' => (string) $rendition->id(),
                'format' => [
                    'id' => (string) $rendition->format()->id(),
                    'name' => $rendition->format()->name(),
                    'categoryId' => (string) $rendition->format()->category()->id(),
                    'categoryName' => $rendition->format()->category()->name(),
                    'prefixesNames' => $rendition->format()->category()->prefixesNames(),
                ],
                'productName' => $rendition->productName(),
                'displayName' => $rendition->displayName(),
                'sellingPrice' => $rendition->sellingPrice()->amount(),
                'adaptations' => $rendition->adaptations(),
                'doneAdaptations' => $rendition->doneAdaptations(),
                'ready' => [] === $rendition->pendingAdaptations(),
                'productId' => null === $rendition->productId() ? null : (string) $rendition->productId(),
            ], $renditions),
            $design->variants()->labels(),
            $design->variants()->archivedLabels(),
        );
    }
}
