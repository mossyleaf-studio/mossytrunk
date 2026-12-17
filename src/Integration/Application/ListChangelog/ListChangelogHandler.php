<?php

declare(strict_types=1);

namespace App\Integration\Application\ListChangelog;

use App\Integration\Application\Changelog\PublishedReleases;
use App\Integration\Application\Changelog\Release;
use App\Integration\Application\Changelog\ReleaseNotesParser;

final readonly class ListChangelogHandler
{
    public function __construct(private PublishedReleases $releases, private ReleaseNotesParser $parser)
    {
    }

    public function __invoke(): Changelog
    {
        $releases = $this->releases->latest();
        if (null === $releases) {
            return new Changelog(false, []);
        }

        return new Changelog(true, array_map(
            fn (Release $release): ReleaseView => new ReleaseView($release->tag, $release->publishedAt, $this->parser->parse($release->body)),
            $releases,
        ));
    }
}
