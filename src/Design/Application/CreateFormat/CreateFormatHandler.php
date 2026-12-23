<?php

declare(strict_types=1);

namespace App\Design\Application\CreateFormat;

use App\Design\Application\FormatAvailability;
use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;
use App\Product\Application\CategoryChoice;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;

final readonly class CreateFormatHandler
{
    public function __construct(
        private FormatRepository $formats,
        private FormatAvailability $availability,
        private CategoryChoice $categories,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CreateFormat $command): Format
    {
        $category = $this->categories->of($command->categoryId);
        $this->availability->assertNameFree($command->name);

        $format = Format::create($this->workspace->current(), $command->name, $category, Money::cents($command->sellingPriceCents), $category->offerVariants($command->variants), $command->adaptations);
        $this->formats->add($format);
        $this->transaction->saveChanges();

        return $format;
    }
}
