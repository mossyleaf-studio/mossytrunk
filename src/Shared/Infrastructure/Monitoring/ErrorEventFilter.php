<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Monitoring;

use App\Shared\Domain\Exception\DomainException;
use Sentry\Event;
use Sentry\EventHint;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final readonly class ErrorEventFilter
{
    private const array SCRUBBED_REQUEST_PARTS = ['headers', 'cookies', 'data', 'query_string', 'env'];

    public function __invoke(Event $event, ?EventHint $hint = null): ?Event
    {
        if ($this->isExpected($hint?->exception)) {
            return null;
        }

        $event->setUser(null);
        $request = array_diff_key($event->getRequest(), array_flip(self::SCRUBBED_REQUEST_PARTS));
        if (isset($request['url']) && is_string($request['url'])) {
            $request['url'] = strtok($request['url'], '?');
        }
        $event->setRequest($request);

        return $event;
    }

    private function isExpected(?\Throwable $exception): bool
    {
        return $exception instanceof DomainException
            || $exception instanceof AuthenticationException
            || $exception instanceof AccessDeniedException
            || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500);
    }
}
