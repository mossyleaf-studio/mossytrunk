<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Monitoring;

use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Infrastructure\Monitoring\ErrorEventFilter;
use App\Tests\Support\DriverFailure;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Symfony\Component\HttpClient\Exception\TransportException;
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
        yield 'unique violation' => [new UniqueConstraintViolationException(new DriverFailure('duplicate key DETAIL: Key (workspace_id, email)=(01J, someone@example.com) already exists.', '23505'), null)];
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

    public function testItSendsADatabaseFailureWithItsClassNotItsMessage(): void
    {
        $exception = new ConnectionException(new DriverFailure('connection to 10.0.0.5 refused for user app password=secret', '08006'), null);
        $event = Event::createEvent();
        $event->setExceptions([new ExceptionDataBag($exception)]);

        $sent = (new ErrorEventFilter())($event, EventHint::fromArray(['exception' => $exception]));

        self::assertSame($event, $sent);
        self::assertSame(ConnectionException::class, $sent->getExceptions()[0]->getValue());
    }

    public function testItSendsAnHttpClientFailureWithItsClassNotItsMessage(): void
    {
        $exception = new TransportException('Could not resolve host https://shop.example/?token=abc');
        $event = Event::createEvent();
        $event->setExceptions([new ExceptionDataBag($exception)]);

        (new ErrorEventFilter())($event, EventHint::fromArray(['exception' => $exception]));

        self::assertSame(TransportException::class, $event->getExceptions()[0]->getValue());
    }

    public function testItKeepsTheMessageOfAnOtherFailure(): void
    {
        $exception = new \LogicException('broken invariant');
        $event = Event::createEvent();
        $event->setExceptions([new ExceptionDataBag($exception)]);

        (new ErrorEventFilter())($event, EventHint::fromArray(['exception' => $exception]));

        self::assertSame('broken invariant', $event->getExceptions()[0]->getValue());
    }

    public function testItSendsACapturedRecordWithoutItsLogContext(): void
    {
        $event = Event::createEvent();
        $event->setExtra(['monolog.channel' => 'app', 'monolog.message' => 'Sync failed', 'monolog.context' => ['email' => 'someone@example.com'], 'monolog.extra' => ['token' => 'abc']]);

        (new ErrorEventFilter())($event);

        self::assertSame(['monolog.channel' => 'app', 'monolog.message' => 'Sync failed'], $event->getExtra());
    }

    public function testItSendsACommandFailureWithoutItsArguments(): void
    {
        $event = Event::createEvent();
        $event->setTags(['console.command' => 'app:orders:cover-rule-discounts']);
        $event->setExtra(['Full command' => "'app:orders:cover-rule-discounts' someone@example.com", 'monolog.channel' => 'console']);

        (new ErrorEventFilter())($event);

        self::assertSame(['monolog.channel' => 'console'], $event->getExtra());
        self::assertSame(['console.command' => 'app:orders:cover-rule-discounts'], $event->getTags());
    }

    public function testItKeepsAnEventWithoutException(): void
    {
        $event = Event::createEvent();

        self::assertSame($event, (new ErrorEventFilter())($event));
    }
}
