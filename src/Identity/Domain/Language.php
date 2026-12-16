<?php

declare(strict_types=1);

namespace App\Identity\Domain;

enum Language: string
{
    case English = 'en';
    case French = 'fr';

    public const self DEFAULT = self::English;

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_column(self::cases(), 'value');
    }
}
