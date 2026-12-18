<?php

declare(strict_types=1);

namespace App\Reference\Application\ChangeReferenceFormat;

use App\Reference\Application\ReferenceRenumbering;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Shared\Application\Transaction;

final readonly class ChangeReferenceFormatHandler
{
    public function __construct(
        private ReferenceFormatRepository $formats,
        private ReferenceRenumbering $renumbering,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ChangeReferenceFormat $command): int
    {
        $format = $this->formats->of($command->kind);
        $format->change($command->template);
        if (!$command->applyToExisting) {
            $this->transaction->saveChanges();

            return 0;
        }

        $renaming = $this->renumbering->renumber($format);
        $renaming->park();
        $this->transaction->saveChanges();
        $renaming->settle();
        $this->transaction->saveChanges();

        return $renaming->count();
    }
}
