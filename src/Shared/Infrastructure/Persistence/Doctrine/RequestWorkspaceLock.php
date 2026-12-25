<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Identity\Infrastructure\Security\SecurityUser;
use App\Identity\Infrastructure\Security\UserProvider;
use App\Shared\Application\LoadedAggregates;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final readonly class RequestWorkspaceLock
{
    public function __construct(
        private WorkspaceLock $lock,
        private TokenStorageInterface $tokens,
        private LoadedAggregates $loaded,
        private UserProvider $users,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 4)]
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $token = $this->tokens->getToken();
        $signedIn = $token?->getUser();
        if (
            !$event->isMainRequest()
            || $request->isMethodSafe()
            || true !== $request->attributes->get(RequestTransaction::OPEN)
            || !$signedIn instanceof SecurityUser
        ) {
            return;
        }

        $this->lock->take();
        $this->loaded->forget();
        $current = $this->users->refreshUser($signedIn);
        if (!$current->workspaceId->equals($signedIn->workspaceId)) {
            throw new UserNotFoundException();
        }
        $token->setUser($current);
    }
}
