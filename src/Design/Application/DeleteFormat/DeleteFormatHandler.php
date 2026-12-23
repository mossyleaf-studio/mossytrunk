<?php

declare(strict_types=1);

namespace App\Design\Application\DeleteFormat;

use App\Design\Domain\DesignRepository;
use App\Design\Domain\Exception\FormatInUse;
use App\Design\Domain\FormatRepository;
use App\Discount\Application\FormatRemovedFromDiscounts;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteFormatHandler
{
    public function __construct(
        private FormatRepository $formats,
        private DesignRepository $designs,
        private Transaction $transaction,
        private FormatRemovedFromDiscounts $formatRemovedFromDiscounts,
    ) {
    }

    public function __invoke(string $formatId): void
    {
        $format = $this->formats->get(Ulid::fromString($formatId));

        $declined = $this->designs->countDeclinedOn($format);
        if ($declined > 0) {
            throw new FormatInUse($format->name(), $declined);
        }

        ($this->formatRemovedFromDiscounts)($format->id(), $format->name());
        $this->formats->remove($format);
        $this->transaction->saveChanges();
    }
}
