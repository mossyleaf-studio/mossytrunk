<?php

declare(strict_types=1);

namespace App\Tests\Support\Concurrency;

use App\Kernel;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Test\TestContainer;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ConcurrencyKernel extends Kernel
{
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/mossytrunk-concurrency/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/mossytrunk-concurrency/log';
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    public function service(string $id, string $container = 'test.service_container'): object
    {
        $locator = $this->getContainer()->get($container);
        \assert($locator instanceof ContainerInterface);
        $service = $locator->get($id);
        \assert($service instanceof $id);

        return $service;
    }

    public function testContainer(string $id = 'test.service_container'): TestContainer
    {
        $container = $this->getContainer()->get($id);
        \assert($container instanceof TestContainer);

        return $container;
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->register(Barrier::class)->addTag('doctrine.event_listener', ['event' => 'onFlush']);
    }
}
