<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Monitoring;

use App\Shared\Domain\Exception\DomainException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Sentry\Event;
use Sentry\EventHint;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\LogoutException;

final readonly class ErrorEventFilter
{
    private const array SCRUBBED_REQUEST_PARTS = ['headers', 'cookies', 'data', 'query_string', 'env'];

    private const array SCRUBBED_EXTRAS = ['monolog.context', 'monolog.extra', 'Full command'];

    public function __construct(private ExceptionMessageScrubber $scrubber = new ExceptionMessageScrubber())
    {
    }

    public function __invoke(Event $event, ?EventHint $hint = null): ?Event
    {
        if ($this->isExpected($hint?->exception)) {
            return null;
        }

        $event->setUser(null);
        $event->setExtra(array_diff_key($event->getExtra(), array_flip(self::SCRUBBED_EXTRAS)));
        $request = array_diff_key($event->getRequest(), array_flip(self::SCRUBBED_REQUEST_PARTS));
        if (isset($request['url']) && is_string($request['url'])) {
            $request['url'] = strtok($request['url'], '?');
        }
        $event->setRequest($request);
        ($this->scrubber)($event, $hint?->exception);

        return $event;
    }

    private function isExpected(?\Throwable $exception): bool
    {
        return $exception instanceof DomainException
            || $exception instanceof AuthenticationException
            || $exception instanceof AccessDeniedException
            || $exception instanceof LogoutException
            || $exception instanceof UniqueConstraintViolationException
            || ($exception instanceof DriverException && '22003' === $exception->getSQLState())
            || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500);
    }
}
