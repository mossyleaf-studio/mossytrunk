<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Domain\Language;
use App\Identity\Domain\User;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\Security\SecurityUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Translation\LocaleSwitcher;

final readonly class ConsoleSignIn
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private EntityManagerInterface $entityManager,
        private TokenStorageInterface $tokens,
        private LocaleSwitcher $locales,
    ) {
    }

    public function asMemberOf(string $workspace): bool
    {
        $found = $this->workspaces->findByName(trim($workspace));
        $member = null === $found ? null : $this->entityManager->getRepository(User::class)->findOneBy(['workspace' => $found]);
        if (null === $member) {
            return false;
        }

        $this->locales->setLocale(($member->language() ?? Language::French)->value);
        $security = SecurityUser::fromUser($member);
        $this->tokens->setToken(new UsernamePasswordToken($security, 'main', $security->getRoles()));

        return true;
    }
}
