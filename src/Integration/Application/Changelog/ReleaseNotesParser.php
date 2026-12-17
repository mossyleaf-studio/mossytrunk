<?php

declare(strict_types=1);

namespace App\Integration\Application\Changelog;

final readonly class ReleaseNotesParser
{
    private const string HEADING = '/^#{1,6}\s+(.+?)\s*$/';
    private const string ITEM = '/^[-*]\s+(?:\*\*(?<scope>[^*]+?):\*\*\s+)?(?<subject>.+?)(?:\s+\(#(?<pullRequest>\d+)\))?$/';

    /**
     * @return list<NoteSection>
     */
    public function parse(string $notes): array
    {
        $titles = [''];
        $items = [[]];
        foreach (preg_split('/\R/', $notes) ?: [] as $line) {
            $line = trim($line);
            if ('' === $line) {
                continue;
            }
            if (1 === preg_match(self::HEADING, $line, $heading)) {
                $titles[] = $heading[1];
                $items[] = [];
                continue;
            }
            $items[array_key_last($items)][] = $this->item($line);
        }

        return array_values(array_filter(
            array_map(static fn (string $title, array $inSection): NoteSection => new NoteSection($title, $inSection), $titles, $items),
            static fn (NoteSection $section): bool => [] !== $section->items,
        ));
    }

    private function item(string $line): NoteItem
    {
        if (1 !== preg_match(self::ITEM, $line, $match)) {
            return new NoteItem(null, $line, null);
        }

        return new NoteItem('' === $match['scope'] ? null : $match['scope'], $match['subject'], isset($match['pullRequest']) ? (int) $match['pullRequest'] : null);
    }
}
