<?php

declare(strict_types=1);

namespace App\Shared\Application;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Service\ResetInterface;

#[AutoconfigureTag('app.forgotten_with_refusal')]
interface ForgottenWithRefusal extends ResetInterface
{
}
