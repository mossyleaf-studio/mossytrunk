<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Application\CurrentUser;
use App\Identity\Domain\User;
use App\Identity\Domain\UserRepository;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final readonly class SecurityCurrentUser implements CurrentUser
{
    public function __construct(
        private TokenStorageInterface $tokens,
        private UserRepository $users,
    ) {
    }

    public function get(): User
    {
        $user = $this->tokens->getToken()?->getUser();
        if (!$user instanceof SecurityUser) {
            throw new \LogicException('No signed-in user.');
        }

        return $this->users->get($user->id);
    }
}
