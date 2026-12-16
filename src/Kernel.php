<?php

declare(strict_types=1);

namespace App;

use App\Identity\Infrastructure\Security\SecurityUser;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    private const PRE_CONTEXT_SECURITY_USER = 'App\\Infrastructure\\Security\\SecurityUser';

    public function boot(): void
    {
        parent::boot();

        if (!class_exists(self::PRE_CONTEXT_SECURITY_USER, false)) {
            class_alias(SecurityUser::class, self::PRE_CONTEXT_SECURITY_USER);
        }
    }

    /**
     * @return list<string>
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
