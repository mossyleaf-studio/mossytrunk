<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpKernel\Profiler\Profile;

trait CountsQueries
{
    private function managedEntitiesOf(KernelBrowser $client, string $url): int
    {
        $client->enableProfiler();
        $client->jsonRequest('GET', $url);
        self::assertResponseIsSuccessful();
        $collector = $this->databaseProfile($client);

        return $collector->getManagedEntityCount();
    }

    private function queriesOf(KernelBrowser $client, string $url): int
    {
        $client->enableProfiler();
        $client->jsonRequest('GET', $url);
        self::assertResponseIsSuccessful();
        $collector = $this->databaseProfile($client);

        return $collector->getQueryCount();
    }

    private function databaseProfile(KernelBrowser $client): DoctrineDataCollector
    {
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);
        self::assertGreaterThan(0, $collector->getQueryCount());

        return $collector;
    }
}
