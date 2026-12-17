<?php

declare(strict_types=1);

namespace App\Fixtures\Factory;

use App\Identity\Domain\Email;
use App\Identity\Domain\User;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** @extends PersistentObjectFactory<User> */
final class UserFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return User::class;
    }

    protected function defaults(): array
    {
        return [
            'accountId' => self::faker()->unique()->uuid(),
            'email' => self::faker()->unique()->safeEmail(),
            'workspace' => WorkspaceFactory::new(),
            'now' => new \DateTimeImmutable(),
        ];
    }

    protected function initialize(): static
    {
        return $this
            ->beforeInstantiate(static fn (array $attributes): array => [
                ...$attributes,
                'email' => \is_string($attributes['email']) ? Email::of($attributes['email']) : $attributes['email'],
            ])
            ->instantiateWith(Instantiator::namedConstructor('join')->disableHydration());
    }
}
