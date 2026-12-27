<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Presentation\Web;

use App\Event\Domain\Event;
use App\Fixtures\Story\ProductionVolumeStory;
use App\Identity\Domain\User;
use App\Identity\Infrastructure\Security\SecurityUser;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;

final class HeavyPagesBudgetTest extends WebTestCase
{
    private const array QUERY_BUDGETS = [
        'dashboard' => 17,
        'product report' => 16,
        'orders list' => 25,
        'event report' => 18,
    ];

    private const array BASELINE_MULTIPLES = [
        'dashboard' => 1.0,
        'product report' => 1.4,
        'orders list' => 3.2,
        'event report' => 1.5,
    ];

    private const int MEASURED_RUNS = 15;

    private const int BASELINE_RUNS = 11;

    private const float BUSY_LOAD_PER_PROCESSOR = 0.5;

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

            self::assertGreaterThan(0, $collector->getQueryCount());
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
        $processors = max(1, \count(preg_grep('/^processor/', file('/proc/cpuinfo') ?: []) ?: []));
        if ((sys_getloadavg()[0] ?? 0.0) > $processors * self::BUSY_LOAD_PER_PROCESSOR) {
            self::markTestSkipped('The machine is busy: wall-clock budgets only mean something on a quiet one.');
        }
        $client = $this->volumeClient();

        foreach ($this->pages() as $page => $url) {
            $client->request('GET', $url);
            $baseline = $this->fastestCalibration();
            $fastest = $this->fastestDuration($client, $url, self::MEASURED_RUNS);

            self::assertLessThanOrEqual(
                self::BASELINE_MULTIPLES[$page] * $baseline,
                $fastest,
                \sprintf('The %s page took its fastest run in %.1f ms, over %.2f times the %.1f ms calibration measured just before it in the same run.', $page, $fastest, self::BASELINE_MULTIPLES[$page], $baseline),
            );
        }
    }

    private function fastestCalibration(): float
    {
        $connection = self::getContainer()->get(Connection::class);
        $fastest = \INF;
        for ($run = 0; $run < self::BASELINE_RUNS; ++$run) {
            $startedAt = hrtime(true);
            $hash = '';
            for ($step = 0; $step < 100_000; ++$step) {
                $hash = md5($hash.$step);
            }
            $connection->fetchOne('SELECT SUM(step) FROM generate_series(1, 500000) AS step');
            $fastest = min($fastest, (hrtime(true) - $startedAt) / 1_000_000);
        }

        return $fastest;
    }

    private function fastestDuration(KernelBrowser $client, string $url, int $runs): float
    {
        $fastest = \INF;
        for ($run = 0; $run < $runs; ++$run) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSame(1, preg_match('/^app;dur=(\d+\.\d)$/', (string) $client->getResponse()->headers->get('Server-Timing'), $matches));
            $fastest = min($fastest, (float) $matches[1]);
        }

        return $fastest;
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
