<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Domain\Email;
use App\Identity\Domain\Language;
use App\Identity\Domain\Theme;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Tests\Support\TestMoment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecurityUserTest extends TestCase
{
    /** @return iterable<string, array{bool}> */
    public static function formerProductPageChoices(): iterable
    {
        yield 'switched on' => [true];
        yield 'switched off' => [false];
    }

    #[DataProvider('formerProductPageChoices')]
    public function testASessionHoldingTheFormerProductPageChoiceKeepsTheUserSignedIn(bool $choice): void
    {
        $user = User::join('account', Email::of('louis@example.com'), Workspace::create('Atelier', TestMoment::get()), TestMoment::get());
        $user->speak(Language::French);
        $user->wear(Theme::of('#ffffff', '#336633'));
        $session = SecurityUser::fromUser($user);

        $restored = $this->restore([
            'id' => (string) $session->id,
            'email' => $session->email,
            'workspaceId' => (string) $session->workspaceId,
            'workspaceName' => $session->workspaceName,
            'language' => 'fr',
            'theme' => ['#ffffff', '#336633'],
            'newProductPage' => $choice,
        ]);

        self::assertEquals($session, $restored);
    }

    public function testASessionWithoutLanguageOrThemeIsStillRead(): void
    {
        $session = SecurityUser::fromUser(User::join('account', Email::of('louis@example.com'), Workspace::create('Atelier', TestMoment::get()), TestMoment::get()));

        $restored = $this->restore(['id' => (string) $session->id, 'email' => $session->email, 'workspaceId' => (string) $session->workspaceId, 'workspaceName' => $session->workspaceName]);

        self::assertEquals($session, $restored);
    }

    /** @param array{id: string, email: ?string, workspaceId: string, workspaceName: string, language?: ?string, theme?: ?array{string, string}, newProductPage?: bool} $data */
    private function restore(array $data): SecurityUser
    {
        $restored = (new \ReflectionClass(SecurityUser::class))->newInstanceWithoutConstructor();
        $restored->__unserialize($data);

        return $restored;
    }
}
