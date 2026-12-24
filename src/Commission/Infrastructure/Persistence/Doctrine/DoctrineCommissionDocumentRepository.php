<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Persistence\Doctrine;

use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use App\Shared\Domain\BusinessTime;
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
            ->andWhere('d.kind = :kind AND (d.kind = :quote OR d.number IS NULL)')
            ->setParameter('kind', $kind->value)
            ->setParameter('quote', DocumentKind::Quote->value)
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
        $rows = $this->ofCommission($commissionId)
            ->select('d.kind')
            ->andWhere('d.kind = :quote OR d.number IS NULL')
            ->setParameter('quote', DocumentKind::Quote->value)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'kind');
    }

    public function issuedInvoices(Ulid $commissionId): array
    {
        /** @var list<CommissionDocument> $invoices */
        $invoices = $this->ofCommission($commissionId)
            ->select('d')
            ->andWhere('d.kind = :kind AND d.number IS NOT NULL')
            ->setParameter('kind', DocumentKind::Invoice->value)
            ->orderBy('d.number', 'ASC')
            ->addOrderBy('d.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $invoices;
    }

    public function highestQuoteNumber(): ?int
    {
        $number = $this->ofWorkspace()
            ->select('MAX(d.number)')
            ->andWhere('d.kind = :kind')
            ->setParameter('kind', DocumentKind::Quote->value)
            ->getQuery()
            ->getSingleScalarResult();

        return null === $number ? null : (int) $number;
    }

    public function lastInvoiceDay(?int $before = null): ?\DateTimeImmutable
    {
        $invoices = $this->invoices()->select('MAX(d.issuedOn)');
        if (null !== $before) {
            $invoices->andWhere('d.number < :before')->setParameter('before', $before);
        }

        return self::day($invoices);
    }

    public function nextInvoiceDay(int $after): ?\DateTimeImmutable
    {
        return self::day($this->invoices()->select('MIN(d.issuedOn)')->andWhere('d.number > :after')->setParameter('after', $after));
    }

    public function remove(CommissionDocument $document): void
    {
        $this->entityManager->remove($document);
    }

    private function invoices(): QueryBuilder
    {
        return $this->ofWorkspace()->andWhere('d.kind = :kind')->setParameter('kind', DocumentKind::Invoice->value);
    }

    private static function day(QueryBuilder $query): ?\DateTimeImmutable
    {
        $day = $query->getQuery()->getSingleScalarResult();

        return \is_string($day) ? BusinessTime::at($day) : null;
    }

    private function ofCommission(Ulid $commissionId): QueryBuilder
    {
        return $this->ofWorkspace()
            ->andWhere('c.id = :commission')
            ->setParameter('commission', $commissionId, UlidType::NAME);
    }

    private function ofWorkspace(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->from(CommissionDocument::class, 'd')->join('d.commission', 'c'), 'c');
    }
}
