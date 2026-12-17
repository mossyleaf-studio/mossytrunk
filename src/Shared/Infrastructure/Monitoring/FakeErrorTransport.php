<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Monitoring;

use Sentry\Event;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Symfony\Contracts\Service\ResetInterface;

final class FakeErrorTransport implements TransportInterface, ResetInterface
{
    /** @var list<Event> */
    private array $events = [];

    public function send(Event $event): Result
    {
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
