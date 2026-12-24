<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE, priority: -10)]
final class FailOnResponse
{
    public const string FAILURE = 'test.failure_on_response';

    public function __invoke(ResponseEvent $event): void
    {
        $failure = $event->getRequest()->server->get(self::FAILURE);
        if ($failure instanceof \Throwable) {
            throw $failure;
        }
    }
}
