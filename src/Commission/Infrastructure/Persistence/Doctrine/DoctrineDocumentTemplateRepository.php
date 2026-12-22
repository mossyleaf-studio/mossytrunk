<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Persistence\Doctrine;

use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentTemplate;
use App\Commission\Domain\DocumentTemplateRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineDocumentTemplateRepository implements DocumentTemplateRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function find(DocumentKind $kind): ?DocumentTemplate
    {
        return $this->scope->findOneBy(DocumentTemplate::class, ['kind' => $kind]);
    }

    public function add(DocumentTemplate $template): void
    {
        $this->entityManager->persist($template);
    }
}
