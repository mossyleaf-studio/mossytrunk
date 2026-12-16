<?php

declare(strict_types=1);

namespace App\Application\Integration\ImportSales;

use App\Domain\Order\OrderRepository;

final readonly class ImportWindow
{
    private const string MARGIN = 'P35D';

    public function __construct(private OrderRepository $orders)
    {
    }

    public function since(string $service): ?\DateTimeImmutable
    {
        return $this->orders->latestImportedPlacedAt($service)?->sub(new \DateInterval(self::MARGIN));
    }
}
