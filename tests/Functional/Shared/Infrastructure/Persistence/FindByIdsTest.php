<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventRepository;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Domain\SupplierRepository;
use App\Tests\Support\ActsAsUser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class FindByIdsTest extends KernelTestCase
{
    use ActsAsUser;

    public function testItReturnsTheEntitiesOfTheWorkspaceKeyedByIdAndNothingForEmptyOrUnknownIds(): void
    {
        self::actAsMemberOf();
        $event = self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06')));
        $supplier = self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $events = self::getContainer()->get(EventRepository::class);
        $suppliers = self::getContainer()->get(SupplierRepository::class);

        self::assertEqualsCanonicalizing([(string) $event], array_keys($events->findByIds([$event, new Ulid()])));
        self::assertSame('Imprimerie du Lac', $suppliers->findByIds([$supplier])[(string) $supplier]->name());
        self::assertSame([], $events->findByIds([]));
    }

    public function testItDoesNotReturnTheEntitiesOfAnotherWorkspace(): void
    {
        self::actAsMemberOf();
        $event = self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06')));
        $supplier = self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();

        self::actAsMemberOf('Autre atelier');

        self::assertSame([], self::getContainer()->get(EventRepository::class)->findByIds([$event]));
        self::assertSame([], self::getContainer()->get(SupplierRepository::class)->findByIds([$supplier]));
    }
}
