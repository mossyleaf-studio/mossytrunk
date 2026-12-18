<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\OrderAlreadyRefunded;
use App\Shared\Domain\Reference;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class OrderLifecycle
{
    #[ORM\Column(length: 16, enumType: OrderStatus::class, options: ['default' => 'open'])]
    private OrderStatus $status = OrderStatus::Open;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $checkedAt = null;

    public function refund(\DateTimeImmutable $refundedAt, Reference $reference): void
    {
        if ($this->isRefunded()) {
            throw new OrderAlreadyRefunded($reference->value);
        }

        $this->status = OrderStatus::Refunded;
        $this->refundedAt = $refundedAt;
    }

    public function cancel(\DateTimeImmutable $cancelledAt, Reference $reference): void
    {
        $this->refund($cancelledAt, $reference);
        $this->status = OrderStatus::Cancelled;
    }

    public function isCancelled(): bool
    {
        return OrderStatus::Cancelled === $this->status;
    }

    public function isRefunded(): bool
    {
        return OrderStatus::Open !== $this->status;
    }

    public function refundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function check(\DateTimeImmutable $checkedAt): void
    {
        $this->checkedAt ??= $checkedAt;
    }

    public function uncheck(): void
    {
        $this->checkedAt = null;
    }

    public function checkedAt(): ?\DateTimeImmutable
    {
        return $this->checkedAt;
    }
}
