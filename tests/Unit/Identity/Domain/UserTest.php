<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\EmptyWorkspaceName;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Tests\Support\Recorded;
use App\Tests\Support\TestMoment;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testFollowsItsMossyleafAccount(): void
    {
        $user = User::join('account', Email::of('louis@example.com'), Workspace::create('Atelier', TestMoment::get()), TestMoment::get());
        self::assertSame('account', Recorded::accountIdOf($user));

        $user->changeEmail(Email::of(' Lou@Example.com '));

        self::assertSame(['account', 'lou@example.com'], [Recorded::accountIdOf($user), $user->email()]);
    }

    public function testAnUnverifiedEmailCanBeReleasedAndAVerifiedOneCannot(): void
    {
        $user = User::join('account', Email::of('louis@example.com'), Workspace::create('Atelier', TestMoment::get()), TestMoment::get());
        self::assertTrue($user->holdsUnverifiedEmailOfAnotherAccount('other'));
        self::assertFalse($user->holdsUnverifiedEmailOfAnotherAccount('account'));

        $user->releaseEmail();
        self::assertNull($user->email());

        $user->changeEmail(Email::of('louis@example.com'));
        self::assertFalse($user->holdsUnverifiedEmailOfAnotherAccount('other'));
    }

    public function testALinkedUserKeepsItsAccount(): void
    {
        $user = User::join('account', Email::of('louis@example.com'), Workspace::create('Atelier', TestMoment::get()), TestMoment::get());

        $this->expectExceptionObject(new EmailAlreadyUsed('louis@example.com'));

        $user->linkAccount('another-account');
    }

    public function testAUserSwitchesTheNewProductPageOnAndOffAgain(): void
    {
        $user = User::join('account', Email::of('louis@example.com'), Workspace::create('Atelier', TestMoment::get()), TestMoment::get());
        self::assertFalse($user->usesNewProductPage());

        $user->turnNewProductPage(true);
        self::assertTrue($user->usesNewProductPage());

        $user->turnNewProductPage(false);
        self::assertFalse($user->usesNewProductPage());
    }

    public function testWorkspaceNameIsRequired(): void
    {
        $this->expectException(EmptyWorkspaceName::class);

        Workspace::create('  ', TestMoment::get());
    }
}
