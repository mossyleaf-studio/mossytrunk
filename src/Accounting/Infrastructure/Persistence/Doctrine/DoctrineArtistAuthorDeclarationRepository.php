<?php

declare(strict_types=1);

namespace App\Accounting\Infrastructure\Persistence\Doctrine;

use App\Accounting\Domain\ArtistAuthorDeclaration;
use App\Accounting\Domain\ArtistAuthorDeclarationRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineArtistAuthorDeclarationRepository implements ArtistAuthorDeclarationRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(ArtistAuthorDeclaration $declaration): void
    {
        $this->entityManager->persist($declaration);
    }

    public function remove(ArtistAuthorDeclaration $declaration): void
    {
        $this->entityManager->remove($declaration);
    }

    public function find(int $year): ?ArtistAuthorDeclaration
    {
        return $this->scope->findOneBy(ArtistAuthorDeclaration::class, ['year' => $year]);
    }

    public function byYear(): array
    {
        $declarations = [];
        foreach ($this->scope->findBy(ArtistAuthorDeclaration::class) as $declaration) {
            $declarations[$declaration->year()] = $declaration;
        }

        return $declarations;
    }
}
