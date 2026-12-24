<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE, priority: -10)]
final class FailOnResponse
{
    public ?\Throwable $failure = null;

    public function __invoke(): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }
    }
}
