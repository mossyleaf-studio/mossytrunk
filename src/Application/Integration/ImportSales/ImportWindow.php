<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Domain\Integration\ServiceConnection;
use App\Domain\Order\OrderRepository;

final readonly class ImportWindow
{
    private const string MARGIN = 'P35D';

    public function __construct(private OrderRepository $orders)
    {
    }

    public function since(ServiceConnection $connection): ?\DateTimeImmutable
    {
        $latest = $this->orders->latestImportedPlacedAt($connection->service());
        if (null === $latest) {
            return null;
        }
        $recent = $latest->sub(new \DateInterval(self::MARGIN));
        $waiting = $connection->waitingSince();

        return null !== $waiting && $waiting < $recent ? $waiting : $recent;
    }
}
