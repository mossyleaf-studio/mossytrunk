<?php

declare(strict_types=1);

namespace App\Reference\Application\ChangeReferenceFormat;

use App\Reference\Application\ReferenceRenumbering;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\Transaction;

final readonly class ChangeReferenceFormatHandler
{
    public function __construct(
        private ReferenceFormatRepository $formats,
        private ReferenceRenumbering $renumbering,
        private AtomicChange $atomically,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ChangeReferenceFormat $command): int
    {
        $format = $this->formats->of($command->kind);
        $format->change($command->template);
        if (!$command->applyToExisting) {
            $this->transaction->commit();

            return 0;
        }

        $renaming = $this->renumbering->renumber($format);
        $this->atomically->apply(function () use ($renaming): void {
            $renaming->park();
            $this->transaction->commit();
            $renaming->settle();
            $this->transaction->commit();
        });

        return $renaming->count();
    }
}
