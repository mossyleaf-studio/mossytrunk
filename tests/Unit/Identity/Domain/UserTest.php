<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Domain;

use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\InvalidAccount;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Tests\Support\TestMoment;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testEmailIsNormalized(): void
    {
        $user = User::join('account', '  Louis@Example.COM ', Workspace::create('Atelier', TestMoment::get()), TestMoment::get());

        self::assertSame('louis@example.com', $user->email());
    }

    public function testRejectsInvalidEmail(): void
    {
        $this->expectException(InvalidAccount::class);

        User::join('account', 'not-an-email', Workspace::create('Atelier', TestMoment::get()), TestMoment::get());
    }

    public function testFollowsItsMossyleafAccount(): void
    {
        $user = User::join('account', 'louis@example.com', Workspace::create('Atelier', TestMoment::get()), TestMoment::get());
        self::assertSame('account', $user->accountId());

        $user->changeEmail(' Lou@Example.com ');

        self::assertSame(['account', 'lou@example.com'], [$user->accountId(), $user->email()]);
    }

    public function testALinkedUserKeepsItsAccount(): void
    {
        $user = User::join('account', 'louis@example.com', Workspace::create('Atelier', TestMoment::get()), TestMoment::get());

        $this->expectExceptionObject(new EmailAlreadyUsed('louis@example.com'));

        $user->linkAccount('another-account');
    }

    public function testChangedEmailMustBeValid(): void
    {
        $user = User::join('account', 'louis@example.com', Workspace::create('Atelier', TestMoment::get()), TestMoment::get());

        $this->expectExceptionObject(new InvalidEmail('lou'));

        $user->changeEmail('lou');
    }

    public function testWorkspaceNameIsRequired(): void
    {
        $this->expectException(InvalidAccount::class);

        Workspace::create('  ', TestMoment::get());
    }
}
