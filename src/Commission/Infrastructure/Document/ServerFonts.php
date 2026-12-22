<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

final class ServerFonts
{
    private const array SAME_METRICS = ['arial', 'times new roman', 'courier new', 'calibri', 'cambria', 'georgia', 'comic sans ms', 'symbol', 'wingdings'];

    /**
     * @param list<string> $used
     * @param list<string> $embedded
     *
     * @return list<string>
     */
    public function missing(array $used, array $embedded): array
    {
        $installed = file(__DIR__.'/server-fonts.txt', \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES);
        $available = array_map(mb_strtolower(...), [...false === $installed ? [] : $installed, ...self::SAME_METRICS, ...$embedded]);

        return array_values(array_filter($used, static fn (string $font): bool => !\in_array(mb_strtolower($font), $available, true)));
    }
}
