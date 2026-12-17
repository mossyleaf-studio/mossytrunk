<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Github;

use App\Integration\Application\Changelog\PublishedReleases;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class FakeGithubReleases implements PublishedReleases, ResetInterface
{
    private bool $unavailable = false;

    public function __construct(
        private readonly GithubReleasePayload $payload,
        #[Autowire('%kernel.project_dir%/tests/Fixtures/github/releases.json')]
        private readonly string $fixture,
    ) {
    }

    public function reset(): void
    {
        $this->unavailable = false;
    }

    public function breakDown(): void
    {
        $this->unavailable = true;
    }

    public function latest(): ?array
    {
        if ($this->unavailable) {
            return null;
        }

        return $this->payload->releases(json_decode((string) file_get_contents($this->fixture), true, flags: \JSON_THROW_ON_ERROR));
    }
}
