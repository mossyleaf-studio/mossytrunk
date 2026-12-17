<?php

declare(strict_types=1);

namespace App\Fixtures\Factory;

use App\Identity\Domain\Workspace;
use App\Sales\Domain\SalesChannel;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

use function Zenstruck\Foundry\Persistence\save;

/** @extends PersistentObjectFactory<Workspace> */
final class WorkspaceFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Workspace::class;
    }

    protected function defaults(): array
    {
        return ['name' => 'Atelier '.self::faker()->unique()->lastName(), 'now' => new \DateTimeImmutable()];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::namedConstructor('openForInvitation')->disableHydration())
            ->afterPersist(static function (Workspace $workspace): void {
                save(SalesChannel::main($workspace, 'Marchés', new \DateTimeImmutable()));
            });
    }
}
