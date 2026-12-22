<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\DownloadDocument\DownloadDocumentHandler;
use App\Commission\Domain\DocumentKind;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/api/commissions/{id}/documents/{kind}', name: 'api_commissions_documents_download', requirements: ['id' => Requirement::ULID], methods: ['GET'], format: 'json')]
final class DownloadDocumentController extends AbstractController
{
    public function __invoke(string $id, DocumentKind $kind, DownloadDocumentHandler $downloadDocument, TranslatorInterface $translator, SluggerInterface $slugger): Response
    {
        $file = $downloadDocument($id, $kind);
        $name = $slugger->slug($translator->trans('commission.document.'.$kind->value).' '.$file->commissionTitle)->lower()->truncate(100);

        return new Response($file->content, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name.'.pdf'),
        ]);
    }
}
