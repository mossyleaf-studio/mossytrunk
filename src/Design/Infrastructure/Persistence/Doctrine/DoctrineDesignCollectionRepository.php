<?php

declare(strict_types=1);

namespace App\Design\Infrastructure\Persistence\Doctrine;

use App\Design\Domain\Design;
use App\Design\Domain\DesignCollection;
use App\Design\Domain\DesignCollectionRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineDesignCollectionRepository implements DesignCollectionRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(DesignCollection $entity): void
    {
        $this->entityManager->persist($entity);
    }

    public function remove(DesignCollection $collection): void
    {
        $this->entityManager->remove($collection);
    }

    public function get(Ulid $id): DesignCollection
    {
        return $this->scope->get(DesignCollection::class, $id, 'collection');
    }

    public function findByIds(array $ids): array
    {
        return $this->scope->findByIds(DesignCollection::class, $ids);
    }

    public function all(): array
    {
        return $this->scope->findBy(DesignCollection::class, orderBy: ['name' => 'ASC', 'id' => 'ASC']);
    }

    public function byProduct(): array
    {
        /** @var list<Design> $designs */
        $designs = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('d', 'c', 'x')->from(Design::class, 'd'), 'd')
            ->join('d.collection', 'c')
            ->join('d.declinations', 'x')
            ->andWhere('x.productId IS NOT NULL')
            ->getQuery()
            ->getResult();

        $byProduct = [];
        foreach ($designs as $design) {
            $collection = $design->collection();
            foreach ($design->declinations() as $declination) {
                $productId = $declination->productId();
                if (null !== $collection && null !== $productId) {
                    $byProduct[(string) $productId] = $collection;
                }
            }
        }

        return $byProduct;
    }
}
