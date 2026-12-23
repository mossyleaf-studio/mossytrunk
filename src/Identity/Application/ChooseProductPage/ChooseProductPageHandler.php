<?php

declare(strict_types=1);

namespace App\Identity\Application\ChooseProductPage;

use App\Identity\Application\CurrentUser;
use App\Shared\Application\Transaction;

final readonly class ChooseProductPageHandler
{
    public function __construct(
        private CurrentUser $user,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(bool $newProductPage): void
    {
        $this->user->get()->turnNewProductPage($newProductPage);
        $this->transaction->saveChanges();
    }
}
