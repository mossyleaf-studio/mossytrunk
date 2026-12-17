<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\EmailTooLong;
use App\Identity\Domain\Exception\InvalidEmail;

final readonly class Email
{
    public const int MAX_LENGTH = 180;

    private function __construct(public string $value)
    {
    }

    public static function of(string $address): self
    {
        $address = mb_strtolower(trim($address));
        if (false === filter_var($address, \FILTER_VALIDATE_EMAIL)) {
            throw new InvalidEmail($address);
        }
        if (mb_strlen($address) > self::MAX_LENGTH) {
            throw new EmailTooLong(self::MAX_LENGTH);
        }

        return new self($address);
    }
}
