<?php

declare(strict_types=1);

namespace App\Design\Application\DeclineDesign;

use App\Design\Domain\DesignRepository;
use App\Design\Domain\FormatRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DeclineDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private FormatRepository $formats,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $formatId): Ulid
    {
        $rendition = $this->designs->get(Ulid::fromString($designId))->decline($this->formats->get(Ulid::fromString($formatId)), $this->clock->now());
        $this->transaction->saveChanges();

        return $rendition->id();
    }
}
