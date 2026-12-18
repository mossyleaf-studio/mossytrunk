<?php

declare(strict_types=1);

namespace App\Identity\Application\ChooseTheme;

use App\Identity\Application\CurrentUser;
use App\Identity\Domain\Theme;
use App\Shared\Application\Transaction;

final readonly class ChooseThemeHandler
{
    public function __construct(
        private CurrentUser $user,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(Theme $theme): void
    {
        $this->user->get()->wear($theme);
        $this->transaction->saveChanges();
    }
}
