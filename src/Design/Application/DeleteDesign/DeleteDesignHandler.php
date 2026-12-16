<?php

declare(strict_types=1);

namespace App\Design\Application\DeleteDesign;

use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId): void
    {
        $design = $this->designs->get(Ulid::fromString($designId));
        $design->assertRemovable();
        $this->designs->remove($design);
        $this->transaction->commit();
    }
}
