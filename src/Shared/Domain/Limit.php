<?php

declare(strict_types=1);

namespace App\Shared\Domain;

final class Limit
{
    public const int AMOUNT = 2_147_483_647;
    public const int QUANTITY = 1_000_000;
    public const int DAYS = 365;
    public const int NOTES = 5_000;
    public const int EXCHANGE_RATE = 1_000;
    public const int PERCENT_ADJUSTMENT = 10_000;
    public const int LIST_ENTRIES = 500;
    public const int PURCHASE_LINES = 1_000;
    public const int SELECTION = 10_000;
    public const int BULK_WRITES = 10_000;
}
