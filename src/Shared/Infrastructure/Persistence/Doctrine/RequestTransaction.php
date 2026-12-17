<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\OwnTransaction;
use App\Shared\Application\Transaction;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final readonly class RequestTransaction
{
    public const string OPEN = '_request_transaction';

    public function __construct(
        private Connection $connection,
        private Transaction $transaction,
        private ManagerRegistry $managers,
        private UnsavedChanges $unsavedChanges,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
    public function begin(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || false === $request->attributes->get('transactional') || self::managesItsOwn($request)) {
            return;
        }

        $this->connection->beginTransaction();
        $request->attributes->set(self::OPEN, true);
    }

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -5)]
    public function commit(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || true !== $request->attributes->get(self::OPEN)) {
            return;
        }

        $request->attributes->set(self::OPEN, false);
        $response = $event->getResponse();
        try {
            if ($response->isClientError() || $response->isServerError()) {
                $this->rollBack();

                return;
            }
            if ($request->isMethodSafe()) {
                $this->unsavedChanges->refuse();
            } else {
                $this->transaction->commit();
            }
            $this->connection->commit();
        } catch (\Throwable $failure) {
            $this->rollBack();
            $this->managers->resetManager();

            throw $failure;
        }
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 100)]
    public function abandon(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        try {
            if (true === $request->attributes->get(self::OPEN)) {
                $request->attributes->set(self::OPEN, false);
                $this->rollBack();
            }
        } finally {
            $this->managers->resetManager();
        }
    }

    private function rollBack(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
    }

    private static function managesItsOwn(Request $request): bool
    {
        $controller = $request->attributes->get('_controller');
        if (!\is_string($controller)) {
            return false;
        }
        $class = strstr($controller, '::', true) ?: $controller;

        return class_exists($class) && [] !== (new \ReflectionClass($class))->getAttributes(OwnTransaction::class);
    }
}
