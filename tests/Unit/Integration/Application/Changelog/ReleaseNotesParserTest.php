<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Application\Changelog;

use App\Integration\Application\Changelog\NoteItem;
use App\Integration\Application\Changelog\NoteSection;
use App\Integration\Application\Changelog\ReleaseNotesParser;
use PHPUnit\Framework\TestCase;

final class ReleaseNotesParserTest extends TestCase
{
    public function testSectionsHoldItemsWithTheirScopeAndPullRequest(): void
    {
        $sections = (new ReleaseNotesParser())->parse("### Features\n\n- **orders:** Ship the order check (#12)\n- Plain subject (#14)\n\n### Bug Fixes\n\n* **stock:** Round the lot cost (#13)\n");

        self::assertEquals([
            new NoteSection('Features', [new NoteItem('orders', 'Ship the order check', 12), new NoteItem(null, 'Plain subject', 14)]),
            new NoteSection('Bug Fixes', [new NoteItem('stock', 'Round the lot cost', 13)]),
        ], $sections);
    }

    public function testAnItemWithoutPullRequestKeepsItsText(): void
    {
        $sections = (new ReleaseNotesParser())->parse("### Chores\n- Tidy (#abc) the fixtures");

        self::assertEquals([new NoteSection('Chores', [new NoteItem(null, 'Tidy (#abc) the fixtures', null)])], $sections);
    }

    public function testUnknownMarkdownStaysPlainTextNeverHtml(): void
    {
        $sections = (new ReleaseNotesParser())->parse("Intro with <script>alert(1)</script> and [a link](http://x)\n\n### Features\n- **a:** <b>bold</b> (#1)");

        self::assertEquals([
            new NoteSection('', [new NoteItem(null, 'Intro with <script>alert(1)</script> and [a link](http://x)', null)]),
            new NoteSection('Features', [new NoteItem('a', '<b>bold</b>', 1)]),
        ], $sections);
    }

    public function testEmptyNotesHaveNoSection(): void
    {
        self::assertSame([], (new ReleaseNotesParser())->parse("\n\n### Features\n\n"));
    }
}
