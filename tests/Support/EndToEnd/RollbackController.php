<?php

declare(strict_types=1);

namespace App\Tests\Support\EndToEnd;

use App\Integration\Infrastructure\Connector\Etsy\FakeEtsyGateway;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use App\Shared\Application\OwnTransaction;
use App\Shared\Infrastructure\Github\FakeGithubReleases;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/_e2e/rollback', name: 'e2e_rollback', methods: ['POST'])]
#[OwnTransaction('It moves the static connection itself')]
final class RollbackController
{
    public function __construct(
        private readonly FakeSumUpGateway $sumUp,
        private readonly FakeEtsyGateway $etsy,
        private readonly FakeWebsiteGateway $website,
        private readonly FakeGithubReleases $releases,
        private readonly FakeMossyDew $mossyDew,
    ) {
    }

    public function __invoke(): Response
    {
        $this->sumUp->reset();
        $this->etsy->reset();
        $this->website->reset();
        $this->releases->reset();
        $this->mossyDew->reset();
        StaticDriver::rollBack();
        StaticDriver::beginTransaction();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
