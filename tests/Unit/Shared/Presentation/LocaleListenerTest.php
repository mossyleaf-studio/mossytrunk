<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Presentation;

use App\Identity\Application\LanguagePreference;
use App\Identity\Domain\Language;
use App\Shared\Presentation\LocaleListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Translation\LocaleSwitcher;

final class LocaleListenerTest extends TestCase
{
    public function testASubRequestDoesNotLookTheSignedInUserUp(): void
    {
        $preference = new class implements LanguagePreference {
            public int $asked = 0;

            public function ofSignedInUser(): Language
            {
                ++$this->asked;

                return Language::DEFAULT;
            }
        };
        $listener = new LocaleListener($preference, new LocaleSwitcher('fr', []));

        $listener->fromSignedInUser(new RequestEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), HttpKernelInterface::SUB_REQUEST));
        self::assertSame(0, $preference->asked);

        $listener->fromSignedInUser(new RequestEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), HttpKernelInterface::MAIN_REQUEST));
        self::assertSame(1, $preference->asked);
    }
}
