<?php

declare(strict_types=1);

namespace App\Design\Application\DeclineDesign;

use App\Design\Domain\DesignRepository;
use App\Design\Domain\GabaritRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DeclineDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private GabaritRepository $gabarits,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $gabaritId): Ulid
    {
        $declination = $this->designs->get(Ulid::fromString($designId))->decline($this->gabarits->get(Ulid::fromString($gabaritId)), $this->clock->now());
        $this->transaction->saveChanges();

        return $declination->id();
    }
}
