<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Web;

use App\Event\Domain\Event;
use App\Fixtures\Story\ProductionVolumeStory;
use App\Identity\Domain\User;
use App\Identity\Infrastructure\Security\SecurityUser;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;

final class HeavyPagesBudgetTest extends WebTestCase
{
    private const array QUERY_BUDGETS = [
        'dashboard' => 16,
        'product report' => 12,
        'orders list' => 25,
        'event report' => 22,
    ];

    private const array MILLISECOND_BUDGETS = [
        'dashboard' => 30,
        'product report' => 40,
        'orders list' => 70,
        'event report' => 40,
    ];

    private const int MEASURED_RUNS = 5;

    private string $eventId;

    public function testHeavyPagesStayWithinTheirQueryBudget(): void
    {
        $client = $this->volumeClient();

        foreach ($this->pages() as $page => $url) {
            $client->enableProfiler();
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $profile = $client->getProfile();
            self::assertInstanceOf(Profile::class, $profile);
            $collector = $profile->getCollector('db');
            self::assertInstanceOf(DoctrineDataCollector::class, $collector);

            self::assertLessThanOrEqual(
                self::QUERY_BUDGETS[$page],
                $collector->getQueryCount(),
                \sprintf('The %s page ran %d queries, over its budget of %d. A new query on purpose means raising the budget in HeavyPagesBudgetTest in the same PR, with the reason in the PR body.', $page, $collector->getQueryCount(), self::QUERY_BUDGETS[$page]),
            );
        }
    }

    #[Group('timing')]
    public function testHeavyPagesStayWithinTheirTimeBudget(): void
    {
        $client = $this->volumeClient();

        foreach ($this->pages() as $page => $url) {
            $client->request('GET', $url);
            $durations = [];
            for ($run = 0; $run < self::MEASURED_RUNS; ++$run) {
                $client->request('GET', $url);
                self::assertResponseIsSuccessful();
                self::assertSame(1, preg_match('/^app;dur=(\d+\.\d)$/', (string) $client->getResponse()->headers->get('Server-Timing'), $matches));
                $durations[] = (float) $matches[1];
            }
            sort($durations);
            $median = $durations[intdiv(self::MEASURED_RUNS, 2)];

            self::assertLessThanOrEqual(
                self::MILLISECOND_BUDGETS[$page],
                $median,
                \sprintf('The %s page took a median of %.1f ms, over its budget of %d ms.', $page, $median, self::MILLISECOND_BUDGETS[$page]),
            );
        }
    }

    private function volumeClient(): KernelBrowser
    {
        $client = self::createClient();
        ProductionVolumeStory::load();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $user = $entityManager->getRepository(User::class)->findOneBy(['accountId' => 'volume']);
        self::assertInstanceOf(User::class, $user);
        $client->loginUser(SecurityUser::fromUser($user));
        $event = $entityManager->getRepository(Event::class)->findOneBy(['name' => 'Japan Expo']);
        self::assertInstanceOf(Event::class, $event);
        $this->eventId = (string) $event->id();
        $client->getKernel()->shutdown();
        $client->getKernel()->boot();

        return $client;
    }

    /**
     * @return array<string, string>
     */
    private function pages(): array
    {
        return [
            'dashboard' => '/dashboard',
            'product report' => '/reports/products',
            'orders list' => '/orders',
            'event report' => '/events/'.$this->eventId,
        ];
    }
}
