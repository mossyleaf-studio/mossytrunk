<?php

declare(strict_types=1);

namespace App\Design\Application\ValidateDesign;

use App\Design\Application\DesignProduction;
use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class ValidateDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private DesignProduction $production,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId): int
    {
        $created = $this->production->produce($this->designs->get(Ulid::fromString($designId)));
        $this->transaction->saveChanges();

        return $created;
    }
}
