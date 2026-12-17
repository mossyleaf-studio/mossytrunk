<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Driver\Exception as DriverException;

final class DriverFailure extends \Exception implements DriverException
{
    public function __construct(string $message, private readonly string $sqlState)
    {
        parent::__construct($message);
    }

    public function getSQLState(): ?string
    {
        return $this->sqlState;
    }
}
