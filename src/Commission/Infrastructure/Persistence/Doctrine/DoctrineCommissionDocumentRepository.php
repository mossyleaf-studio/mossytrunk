<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Persistence\Doctrine;

use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineCommissionDocumentRepository implements CommissionDocumentRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(CommissionDocument $document): void
    {
        $this->entityManager->persist($document);
    }

    public function find(Ulid $commissionId, DocumentKind $kind): ?CommissionDocument
    {
        $document = $this->ofCommission($commissionId)
            ->select('d')
            ->andWhere('d.kind = :kind')
            ->setParameter('kind', $kind->value)
            ->getQuery()
            ->getOneOrNullResult();

        return $document instanceof CommissionDocument ? $document : null;
    }

    public function get(Ulid $commissionId, DocumentKind $kind): CommissionDocument
    {
        return $this->find($commissionId, $kind) ?? throw new NotFound('commission_document', (string) $commissionId);
    }

    public function kindsOf(Ulid $commissionId): array
    {
        /** @var list<array{kind: DocumentKind}> $rows */
        $rows = $this->ofCommission($commissionId)->select('d.kind')->getQuery()->getArrayResult();

        return array_column($rows, 'kind');
    }

    public function remove(CommissionDocument $document): void
    {
        $this->entityManager->remove($document);
    }

    private function ofCommission(Ulid $commissionId): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->from(CommissionDocument::class, 'd')->join('d.commission', 'c'), 'c')
            ->andWhere('c.id = :commission')
            ->setParameter('commission', $commissionId, UlidType::NAME);
    }
}
