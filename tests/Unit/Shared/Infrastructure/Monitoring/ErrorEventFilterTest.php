<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Monitoring;

use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Infrastructure\Monitoring\ErrorEventFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\EventHint;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class ErrorEventFilterTest extends TestCase
{
    /**
     * @return iterable<string, array{\Throwable}>
     */
    public static function expected(): iterable
    {
        yield 'domain' => [new NegativeAmount('price')];
        yield 'not found' => [new NotFoundHttpException()];
        yield 'forbidden' => [new AccessDeniedHttpException()];
        yield 'access denied' => [new AccessDeniedException()];
        yield 'authentication' => [new AuthenticationException()];
    }

    #[DataProvider('expected')]
    public function testItDropsWhatTheApplicationAnswersItself(\Throwable $exception): void
    {
        self::assertNull((new ErrorEventFilter())(Event::createEvent(), EventHint::fromArray(['exception' => $exception])));
    }

    public function testItKeepsAServerFailure(): void
    {
        $event = Event::createEvent();

        self::assertSame($event, (new ErrorEventFilter())($event, EventHint::fromArray(['exception' => new ServiceUnavailableHttpException()])));
    }

    public function testItKeepsAnEventWithoutException(): void
    {
        $event = Event::createEvent();

        self::assertSame($event, (new ErrorEventFilter())($event));
    }
}
