<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Monitoring;

use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Infrastructure\Monitoring\ErrorEventFilter;
use App\Shared\Infrastructure\Persistence\Doctrine\RequestTransaction;
use App\Shared\Presentation\Api\DomainExceptionListener;
use App\Shared\Presentation\Api\NumericOverflowListener;
use App\Shared\Presentation\Api\UniqueConstraintViolationListener;
use App\Tests\Support\DriverFailure;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\EventHint;
use Symfony\Component\Finder\Finder;

final class ErrorEventFilterGuardTest extends TestCase
{
    private const string DUPLICATE = 'duplicate key value violates unique constraint "uniq" DETAIL: Key (email)=(someone@example.com) already exists.';

    public function testEveryExceptionListenerIsAccountedFor(): void
    {
        $listeners = [];
        foreach ((new Finder())->files()->in(__DIR__.'/../../../../../src')->name('*.php')->contains('KernelEvents::EXCEPTION') as $file) {
            $listeners[] = basename($file->getFilename(), '.php');
        }
        sort($listeners);

        $known = array_map(static fn (string $class): string => substr($class, (int) strrpos($class, '\\') + 1), array_keys(self::answered()));
        sort($known);

        self::assertSame($known, $listeners, 'a kernel.exception listener is new: list the exceptions it turns into a 4xx in answered() so ErrorEventFilter drops them');
    }

    public function testErrorTrackingDropsEveryExceptionAnsweredWithA4xx(): void
    {
        foreach (self::answered() as $listener => $exceptions) {
            foreach ($exceptions as $exception) {
                self::assertNull(
                    (new ErrorEventFilter())(Event::createEvent(), EventHint::fromArray(['exception' => $exception])),
                    $listener.' answers '.$exception::class.' itself: the filter must drop it',
                );
            }
        }
    }

    /**
     * @return array<class-string, list<\Throwable>>
     */
    private static function answered(): array
    {
        return [
            DomainExceptionListener::class => [new NegativeAmount('price'), new NotFound('product', '01J')],
            UniqueConstraintViolationListener::class => [new UniqueConstraintViolationException(new DriverFailure(self::DUPLICATE, '23505'), null)],
            NumericOverflowListener::class => [new DriverException(new DriverFailure('value "3000000000" is out of range for type integer', '22003'), null)],
            RequestTransaction::class => [],
        ];
    }
}
