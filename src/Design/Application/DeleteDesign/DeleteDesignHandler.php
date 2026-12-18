<?php

declare(strict_types=1);

namespace App\Design\Application\DeleteDesign;

use App\Design\Domain\DesignRemoval;
use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private DesignRemoval $removal,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $this->removal->remove($design);
        $this->transaction->saveChanges();
    }
}
