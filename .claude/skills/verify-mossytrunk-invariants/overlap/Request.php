<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Overlap;

use App\Integration\Application\ExternalSale;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Kernel;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class Request extends Kernel
{
    public ?SecurityUser $user = null;
    public bool $catches = false;
    public bool $failsOnLockWait = false;
    public string $answer = '';
    private ?KernelBrowser $client = null;

    public function getCacheDir(): string
    {
        return '/tmp/mossytrunk-invariants/cache';
    }

    public function getLogDir(): string
    {
        return '/tmp/mossytrunk-invariants/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->register(Pause::class)->addTag('doctrine.middleware');
    }

    public function services(): ContainerInterface
    {
        return $this->getContainer()->get('test.service_container');
    }

    public function fresh(): void
    {
        $this->getContainer()->get('doctrine')->resetManager();
        $this->getContainer()->get('services_resetter')->reset();
        if (null !== $this->user) {
            $this->services()->get('security.token_storage')->setToken(new UsernamePasswordToken($this->user, 'main', $this->user->getRoles()));
        }
    }

    public function connection(): Connection
    {
        return $this->getContainer()->get('doctrine')->getConnection();
    }

    /**
     * @param array{string, string, array<mixed>|null, list<ExternalSale>} $call
     */
    public function send(array $call): ?\Throwable
    {
        [$method, $url, $body, $sales] = $call;
        $this->services()->get(FakeWebsiteGateway::class)->willReturn($sales);
        $connection = $this->connection();
        if ($this->failsOnLockWait) {
            $connection->executeStatement("SET lock_timeout = '2ms'");
        }
        $client = $this->client();
        try {
            $client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));
            $response = $client->getResponse();
            $this->answer = (string) $response->getContent();

            return $response->isSuccessful() ? null : new \RuntimeException("{$response->getStatusCode()} {$this->answer}", $response->getStatusCode());
        } catch (\Throwable $refusal) {
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            return $refusal;
        }
    }

    private function client(): KernelBrowser
    {
        if (null === $this->client) {
            $this->client = $this->services()->get('test.client');
            $this->client->disableReboot();
            $this->client->catchExceptions($this->catches);
            $this->client->loginUser($this->user);
        }

        return $this->client;
    }
}
