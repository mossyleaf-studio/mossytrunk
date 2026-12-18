<?php

declare(strict_types=1);

namespace App\Identity\Application\ChooseLanguage;

use App\Identity\Application\CurrentUser;
use App\Identity\Domain\Language;
use App\Shared\Application\Transaction;

final readonly class ChooseLanguageHandler
{
    public function __construct(
        private CurrentUser $user,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(Language $language): void
    {
        $this->user->get()->speak($language);
        $this->transaction->saveChanges();
    }
}
