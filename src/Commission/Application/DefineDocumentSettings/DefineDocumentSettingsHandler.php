<?php

declare(strict_types=1);

namespace App\Commission\Application\DefineDocumentSettings;

use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\DocumentSettingsRepository;
use App\Commission\Domain\SellerDetails;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;

final readonly class DefineDocumentSettingsHandler
{
    public function __construct(
        private DocumentSettingsRepository $settings,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(SellerDetails $seller, int $firstInvoiceNumber): void
    {
        $settings = $this->settings->current();
        if (null === $settings) {
            $settings = DocumentSettings::of($this->workspace->current());
            $this->settings->add($settings);
        }
        $settings->define($seller, $firstInvoiceNumber);
        $this->transaction->saveChanges();
    }
}
