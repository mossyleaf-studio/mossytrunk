<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

final class UnknownDonation extends InvalidEvent
{
    public function __construct(string $donationId)
    {
        parent::__construct('event.unknown_donation', ['id' => $donationId]);
    }
}
