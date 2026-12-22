<?php

declare(strict_types=1);

namespace App\Accounting\Application\WithdrawArtistAuthorDeclaration;

use App\Accounting\Domain\ArtistAuthorDeclarationRepository;
use App\Shared\Application\Transaction;

final readonly class WithdrawArtistAuthorDeclarationHandler
{
    public function __construct(
        private ArtistAuthorDeclarationRepository $declarations,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(int $year): void
    {
        $declaration = $this->declarations->find($year);
        if (null !== $declaration) {
            $this->declarations->remove($declaration);
            $this->transaction->saveChanges();
        }
    }
}
