<?php

declare(strict_types=1);

namespace App\Tests\Support\PhpStan;

use ShipMonk\PHPStan\DeadCode\Provider\ReflectionBasedMemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use Symfony\Component\Validator\Constraint;

final class ConstraintMethodUsageProvider extends ReflectionBasedMemberUsageProvider
{
    protected function shouldMarkMethodAsUsed(\ReflectionMethod $method): ?VirtualUsageData
    {
        return [] === $method->getAttributes(Constraint::class, \ReflectionAttribute::IS_INSTANCEOF)
            ? null
            : VirtualUsageData::withNote('Called by the validator');
    }
}
