<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

use App\Shared\Domain\Money;

final class DocumentFormat
{
    public static function money(Money $amount): string
    {
        return (string) new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::CURRENCY)->formatCurrency($amount->amount() / 100, 'EUR');
    }

    public static function date(\DateTimeImmutable $day): string
    {
        return (string) new \IntlDateFormatter(\Locale::getDefault(), \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $day->getTimezone())->format($day);
    }
}
