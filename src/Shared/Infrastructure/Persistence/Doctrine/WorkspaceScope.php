<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\Workspace;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Exception\NotFound;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class WorkspaceScope
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceContext $workspace,
    ) {
    }

    public function workspace(): Workspace
    {
        return $this->workspace->current();
    }

    /**
     * @template T of QueryBuilder
     *
     * @param T $query
     *
     * @return T
     */
    public function restrict(QueryBuilder $query, string $alias): QueryBuilder
    {
        $query->andWhere($alias.'.workspace = :workspace');
        $query->setParameter('workspace', $this->workspace->current()->id(), UlidType::NAME);

        return $query;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>       $entity
     * @param array<string, mixed>  $criteria
     * @param array<string, string> $orderBy
     *
     * @return list<T>
     */
    public function findBy(string $entity, array $criteria = [], array $orderBy = []): array
    {
        return $this->entityManager->getRepository($entity)->findBy(['workspace' => $this->workspace->current(), ...$criteria], $orderBy);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $entity
     * @param array<string, mixed> $criteria
     *
     * @return T|null
     */
    public function findOneBy(string $entity, array $criteria): ?object
    {
        return $this->entityManager->getRepository($entity)->findOneBy(['workspace' => $this->workspace->current(), ...$criteria]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $entity
     *
     * @return T
     */
    public function get(string $entity, Ulid $id, string $kind): object
    {
        return $this->find($entity, $id) ?? throw new NotFound($kind, (string) $id);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $entity
     *
     * @return T|null
     */
    public function find(string $entity, Ulid $id): ?object
    {
        $found = $this->entityManager->find($entity, $id);
        if (null !== $found) {
            $this->entityManager->initializeObject($found);
        }
        $owner = null === $found ? null : $this->entityManager->getClassMetadata($entity)->getFieldValue($found, 'workspace');

        return $owner instanceof Workspace && $owner->id()->equals($this->workspace->current()->id()) ? $found : null;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $entity
     * @param list<Ulid>      $ids
     *
     * @return array<string, T>
     */
    public function findByIds(string $entity, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $found = (array) $this->restrict($this->entityManager->createQueryBuilder()->select('e')->from($entity, 'e'), 'e')
            ->andWhere('e.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $ids), ArrayParameterType::STRING)
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($found as $item) {
            if ($item instanceof $entity) {
                $id = $this->entityManager->getUnitOfWork()->getSingleIdentifierValue($item);
                if ($id instanceof Ulid) {
                    $byId[(string) $id] = $item;
                }
            }
        }

        return $byId;
    }

    /**
     * @param class-string         $entity
     * @param array<string, mixed> $criteria
     */
    public function count(string $entity, array $criteria): int
    {
        return $this->entityManager->getRepository($entity)->count(['workspace' => $this->workspace->current(), ...$criteria]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $entity
     *
     * @return T|null
     */
    public function namedIgnoringCase(string $entity, string $name): ?object
    {
        $result = $this->restrict($this->entityManager->createQueryBuilder()->select('n')->from($entity, 'n'), 'n')
            ->andWhere('LOWER(n.name) = LOWER(:name)')
            ->setParameter('name', trim($name))
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof $entity ? $result : null;
    }
}
