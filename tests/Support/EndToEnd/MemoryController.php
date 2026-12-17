<?php

declare(strict_types=1);

namespace App\Tests\Support\EndToEnd;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/_e2e/memory', name: 'e2e_memory', methods: ['GET'])]
final class MemoryController
{
    public function __invoke(): JsonResponse
    {
        gc_collect_cycles();

        return new JsonResponse(['bytes' => memory_get_usage()]);
    }
}
