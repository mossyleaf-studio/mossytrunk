<?php

declare(strict_types=1);

namespace App\Event\Application\UpdateEvent;

use App\Event\Domain\EventRepository;
use App\Event\Domain\EventScheduler;
use App\Event\Domain\Exception\OrdersOutsidePeriod;
use App\Order\Domain\OrderCounts;
use App\Shared\Application\Transaction;
use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateEventHandler
{
    public function __construct(
        private EventRepository $events,
        private EventScheduler $scheduler,
        private OrderCounts $orders,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(UpdateEvent $command): void
    {
        $event = $this->events->get(Ulid::fromString($command->eventId));
        $period = DateRange::fromDates($command->startDate, $command->endDate);

        $this->scheduler->ensureFree($period, $event->id());

        $ordersOutside = $this->orders->countOutside($event->id(), $period);
        if ($ordersOutside > 0) {
            throw new OrdersOutsidePeriod($ordersOutside);
        }

        $event->describe($command->name, $command->location);
        $event->reschedule($period);
        $event->planReadiness($command->readyDaysBefore);
        $this->transaction->commit();
    }
}
