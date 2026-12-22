<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/document-template-example', name: 'api_document_template_example', methods: ['GET'], format: 'json')]
final class ExampleTemplateController extends AbstractController
{
    public function __invoke(Request $request, #[Autowire('%kernel.project_dir%/src/Commission/Infrastructure/Document')] string $directory): Response
    {
        $locale = 'fr' === $request->getLocale() ? 'fr' : 'en';

        $name = 'fr' === $locale ? 'modele-exemple.docx' : 'example-template.docx';

        return new Response((string) file_get_contents("$directory/example.$locale.docx"), headers: [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name),
        ]);
    }
}
