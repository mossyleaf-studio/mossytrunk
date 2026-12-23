<?php

declare(strict_types=1);

namespace App\Design\Application\UpdateFormat;

use App\Design\Application\FormatAvailability;
use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;
use App\Product\Application\CategoryChoice;
use App\Product\Application\CategoryFormats;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateFormatHandler
{
    public function __construct(
        private FormatRepository $formats,
        private FormatAvailability $availability,
        private CategoryChoice $categories,
        private CategoryFormats $categoryFormats,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(UpdateFormat $command): Format
    {
        $category = $this->categories->of($command->categoryId);
        $format = $this->formats->get(Ulid::fromString($command->formatId));
        $this->availability->assertNameFree($command->name, $format);

        $variants = $this->categoryFormats->gaining($category, static fn (): array => $category->offerVariants($command->variants));

        $format->describe($command->name, $category, Money::cents($command->sellingPriceCents), $variants, $command->adaptations);
        $this->transaction->saveChanges();

        return $format;
    }
}
