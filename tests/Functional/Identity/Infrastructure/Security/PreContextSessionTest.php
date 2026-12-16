<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Infrastructure\Security;

use App\Identity\Infrastructure\Security\SecurityUser;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class PreContextSessionTest extends KernelTestCase
{
    #[Test]
    public function aSessionStoredUnderTheOldClassNameStillSignsTheUserIn(): void
    {
        self::bootKernel();
        $id = (string) new Ulid();
        $old = 'App\\Infrastructure\\Security\\SecurityUser';
        $payload = \sprintf(
            'O:%d:"%s":6:{s:2:"id";s:26:"%s";s:5:"email";s:7:"a@b.com";s:11:"workspaceId";s:26:"%s";s:13:"workspaceName";s:1:"w";s:8:"language";N;s:5:"theme";N;}',
            \strlen($old),
            $old,
            $id,
            $id,
        );

        $user = unserialize($payload);

        self::assertInstanceOf(SecurityUser::class, $user);
        self::assertSame('a@b.com', $user->email);
    }
}
