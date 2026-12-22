<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Accounting\Application\WithdrawArtistAuthorDeclaration\WithdrawArtistAuthorDeclarationHandler;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/accounting/artist-author/{year}/declaration', name: 'api_accounting_withdraw_artist_author', requirements: ['year' => RouteRequirement::YEAR], methods: ['DELETE'], format: 'json')]
final class WithdrawArtistAuthorDeclarationController extends AbstractController
{
    public function __invoke(int $year, WithdrawArtistAuthorDeclarationHandler $withdraw): Response
    {
        $withdraw($year);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
