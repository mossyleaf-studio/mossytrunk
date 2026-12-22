<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\DeleteCustomer\DeleteCustomerHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/api/customers/{id}', name: 'api_customers_delete', requirements: ['id' => Requirement::ULID], methods: ['DELETE'], format: 'json')]
final class DeleteCustomerController extends AbstractController
{
    public function __invoke(string $id, DeleteCustomerHandler $deleteCustomer): Response
    {
        $deleteCustomer($id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
