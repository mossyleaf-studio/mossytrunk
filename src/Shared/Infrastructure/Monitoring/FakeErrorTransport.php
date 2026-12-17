<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Monitoring;

use Sentry\Event;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class FakeErrorTransport implements TransportInterface, ResetInterface
{
    /** @var list<Event> */
    private array $events = [];

    public function __construct(#[Autowire(env: 'default::SENTRY_DSN')] private readonly ?string $dsn)
    {
    }

    public function send(Event $event): Result
    {
        if (null === $this->dsn) {
            return new Result(ResultStatus::skipped());
        }

        $this->events[] = $event;

        return new Result(ResultStatus::success(), $event);
    }

    public function close(?int $timeout = null): Result
    {
        return new Result(ResultStatus::success());
    }

    public function reset(): void
    {
        $this->events = [];
    }

    /**
     * @return list<Event>
     */
    public function events(): array
    {
        return $this->events;
    }
}
