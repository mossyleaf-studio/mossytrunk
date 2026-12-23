<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

use App\Shared\Domain\Money;

final class DocumentFormat
{
    public static function number(int $number): string
    {
        return \sprintf('%04d', $number);
    }

    public static function bullets(?string $details): string
    {
        $points = preg_replace('/^\s*(?:[-•*]\s+)?|\s+$/u', '', explode("\n", $details ?? ''));

        return implode("\n", array_map(static fn (string $point): string => '• '.$point, array_filter($points, static fn (string $point): bool => '' !== $point)));
    }

    public static function money(Money $amount): string
    {
        return (string) new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::CURRENCY)->formatCurrency($amount->amount() / 100, 'EUR');
    }

    public static function date(\DateTimeImmutable $day): string
    {
        return (string) new \IntlDateFormatter(\Locale::getDefault(), \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $day->getTimezone())->format($day);
    }
}
