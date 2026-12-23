<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Routing;

use App\Shared\Application\OwnTransaction;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Routing\RouteCollection;

#[AsDecorator('routing.loader')]
final readonly class OwnTransactionRoutes implements LoaderInterface
{
    public function __construct(#[AutowireDecorated] private LoaderInterface $routes)
    {
    }

    public function load(mixed $resource, ?string $category = null): mixed
    {
        $loaded = $this->routes->load($resource, $category);
        if ($loaded instanceof RouteCollection) {
            foreach ($loaded as $route) {
                if ($this->managesItsOwn($route->getDefault('_controller'))) {
                    $route->setDefault('transactional', false);
                }
            }
        }

        return $loaded;
    }

    public function supports(mixed $resource, ?string $category = null): bool
    {
        return $this->routes->supports($resource, $category);
    }

    public function getResolver(): LoaderResolverInterface
    {
        return $this->routes->getResolver();
    }

    public function setResolver(LoaderResolverInterface $resolver): void
    {
        $this->routes->setResolver($resolver);
    }

    private function managesItsOwn(mixed $controller): bool
    {
        if (!\is_string($controller)) {
            return false;
        }
        $class = strstr($controller, '::', true) ?: $controller;

        return class_exists($class) && [] !== (new \ReflectionClass($class))->getAttributes(OwnTransaction::class);
    }
}
