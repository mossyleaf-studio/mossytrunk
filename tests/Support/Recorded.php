<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\User;
use App\Order\Domain\OrderLifecycle;
use App\Order\Domain\OrderLine;
use App\Shared\Domain\Money;

final class Recorded
{
    public static function discountOf(OrderLine $line): Money
    {
        $discount = (new \ReflectionProperty($line, 'discount'))->getValue($line);

        return $discount instanceof Money ? $discount : throw new \LogicException('An order line records its discount as money.');
    }

    public static function checkedAtOf(OrderLifecycle $lifecycle): ?\DateTimeImmutable
    {
        $checkedAt = (new \ReflectionProperty($lifecycle, 'checkedAt'))->getValue($lifecycle);

        return null === $checkedAt || $checkedAt instanceof \DateTimeImmutable ? $checkedAt : throw new \LogicException('An order records when it was checked.');
    }

    public static function accountIdOf(User $user): ?string
    {
        $accountId = (new \ReflectionProperty($user, 'accountId'))->getValue($user);

        return null === $accountId || \is_string($accountId) ? $accountId : throw new \LogicException('A user records its account as a string.');
    }
}
