<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

final class DocxFonts
{
    private const string TEXT_PARTS = '#^word/(document\d*|styles|header\d*|footer\d*)\.xml$#';

    /**
     * @param array<string, string> $entries
     *
     * @return list<string>
     */
    public static function used(array $entries): array
    {
        $fonts = [];
        foreach ($entries as $name => $data) {
            if (1 !== preg_match(self::TEXT_PARTS, $name)) {
                continue;
            }
            preg_match_all('/<w:rFonts\b[^>]*>/', $data, $tags);
            foreach ($tags[0] as $tag) {
                $fonts = [...$fonts, ...self::namedIn($tag, $entries['word/theme/theme1.xml'] ?? '')];
            }
        }

        return array_values(array_unique($fonts));
    }

    /**
     * @param array<string, string> $entries
     *
     * @return list<string>
     */
    public static function embedded(array $entries): array
    {
        preg_match_all('#<w:font w:name="([^"]*)"[^>]*(?<!/)>(.*?)</w:font>#s', $entries['word/fontTable.xml'] ?? '', $fonts, \PREG_SET_ORDER);
        $embedded = array_filter($fonts, static fn (array $font): bool => str_contains($font[2], '<w:embed'));

        return array_values(array_map(static fn (array $font): string => html_entity_decode($font[1], \ENT_XML1), $embedded));
    }

    /**
     * @return list<string>
     */
    private static function namedIn(string $tag, string $theme): array
    {
        preg_match_all('/w:(?:ascii|hAnsi)="([^"]+)"/', $tag, $named);
        preg_match_all('/w:(?:ascii|hAnsi)Theme="(major|minor)[^"]*"/', $tag, $themed);
        $fonts = array_map(static fn (string $font): string => html_entity_decode($font, \ENT_XML1), $named[1]);
        foreach ($themed[1] as $family) {
            if (1 === preg_match('#<a:'.$family.'Font>\s*<a:latin typeface="([^"]+)"#', $theme, $latin)) {
                $fonts[] = html_entity_decode($latin[1], \ENT_XML1);
            }
        }

        return $fonts;
    }
}
