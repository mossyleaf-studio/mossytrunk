<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Domain\Email;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Support\TestMoment;
use PHPUnit\Framework\TestCase;

final class SecurityUserTest extends TestCase
{
    public function testTheSessionKeepsTheProductPageChoiceAndOneFromBeforeItReadsAsOff(): void
    {
        $user = User::join('account', Email::of('louis@example.com'), Workspace::create('Atelier', TestMoment::get()), TestMoment::get());
        $user->turnNewProductPage(true);
        $session = SecurityUser::fromUser($user);

        $reread = unserialize(serialize($session));
        self::assertInstanceOf(SecurityUser::class, $reread);
        self::assertTrue($reread->newProductPage);

        $older = ['id' => (string) $session->id, 'email' => $session->email, 'workspaceId' => (string) $session->workspaceId, 'workspaceName' => $session->workspaceName];
        $restored = (new \ReflectionClass(SecurityUser::class))->newInstanceWithoutConstructor();
        $restored->__unserialize($older);

        self::assertFalse($restored->newProductPage);
    }
}
