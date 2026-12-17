<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Github;

use App\Integration\Application\Changelog\Release;
use App\Shared\Infrastructure\Http\Json;

final readonly class GithubReleasePayload
{
    /**
     * @return list<Release>
     */
    public function releases(mixed $payload): array
    {
        return array_map(
            static fn (array $release): Release => new Release(Json::string($release['tag_name'] ?? null), Json::string($release['published_at'] ?? null), Json::string($release['body'] ?? null)),
            Json::objects($payload),
        );
    }
}
