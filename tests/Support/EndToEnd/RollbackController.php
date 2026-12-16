<?php

declare(strict_types=1);

namespace App\Tests\Support\EndToEnd;

use App\Shared\Application\OwnTransaction;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/_e2e/rollback', name: 'e2e_rollback', methods: ['POST'])]
#[OwnTransaction('It moves the static connection itself')]
final class RollbackController
{
    public function __invoke(): Response
    {
        StaticDriver::rollBack();
        StaticDriver::beginTransaction();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
