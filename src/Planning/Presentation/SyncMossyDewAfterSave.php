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
    private const array SAVES_NOTHING = ['api_mossydew_projects', 'api_orders_preview', 'api_commission_work_preview', 'api_late_releases_preview'];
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
        $route = $request->attributes->getString('_route');
        $saved = !$request->isMethodSafe() && !\in_array($route, self::SAVES_NOTHING, true);
        $due = $saved || \in_array($route, self::PLANNING_OPENED, true);
        if ($due && $event->getResponse()->isSuccessful() && null !== $this->security->getUser()) {
            $this->timeLimit->allow(self::SYNC_TIME_LIMIT_SECONDS, $this->sync);
        }
    }
}
