<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\Connectors;
use App\Integration\Application\Exception\CatalogueTooLarge;
use App\Integration\Application\Exception\UnreadableCatalogue;
use App\Integration\Application\ImportCatalogue\ImportCatalogueHandler;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/services/{service}/catalogue', name: 'api_services_catalogue_import', requirements: ['service' => RouteRequirement::SERVICE], methods: ['POST'], format: 'json')]
final class ImportCatalogueController extends AbstractController
{
    public const int MAX_BYTES = 5 * 1024 * 1024;

    public function __invoke(string $service, Request $request, ImportCatalogueHandler $import, Connectors $connectors): JsonResponse
    {
        $file = $request->files->get('file');
        if ($this->isTooLarge($file, $request)) {
            throw new CatalogueTooLarge($connectors->labelOf($service), self::MAX_BYTES);
        }
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new UnreadableCatalogue($connectors->labelOf($service));
        }

        return $this->json($import($service, $file->getContent()));
    }

    private function isTooLarge(mixed $file, Request $request): bool
    {
        if (!$file instanceof UploadedFile) {
            return $request->server->getInt('CONTENT_LENGTH') > self::MAX_BYTES;
        }

        return \UPLOAD_ERR_INI_SIZE === $file->getError() || ($file->isValid() && $file->getSize() > self::MAX_BYTES);
    }
}
