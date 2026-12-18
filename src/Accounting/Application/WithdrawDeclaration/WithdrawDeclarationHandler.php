<?php

declare(strict_types=1);

namespace App\Accounting\Application\WithdrawDeclaration;

use App\Accounting\Domain\DeclarationPeriod;
use App\Accounting\Domain\UrssafDeclarationRepository;
use App\Shared\Application\Transaction;

final readonly class WithdrawDeclarationHandler
{
    public function __construct(
        private UrssafDeclarationRepository $declarations,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $periodKey): void
    {
        $declaration = $this->declarations->find(DeclarationPeriod::fromKey($periodKey)->key());
        if (null !== $declaration) {
            $this->declarations->remove($declaration);
            $this->transaction->saveChanges();
        }
    }
}
