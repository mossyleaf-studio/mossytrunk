<?php

declare(strict_types=1);

namespace App\Planning\Presentation;

use App\Planning\Application\SyncMossyDew\SyncMossyDewHandler;
use App\Shared\Presentation\TimeLimit;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::TERMINATE)]
final readonly class SyncMossyDewAfterSave
{
    private const array PLANNING_OPENED = ['planning', 'api_planning_show'];
    private const int SYNC_TIME_LIMIT_SECONDS = 300;

    public function __construct(
        private SyncMossyDewHandler $sync,
        private Security $security,
        private TimeLimit $timeLimit,
    ) {
    }

    public function __invoke(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $due = !$request->isMethodSafe() || \in_array($request->attributes->getString('_route'), self::PLANNING_OPENED, true);
        if ($due && $event->getResponse()->isSuccessful() && null !== $this->security->getUser()) {
            $this->timeLimit->allow(self::SYNC_TIME_LIMIT_SECONDS, $this->sync);
        }
    }
}
