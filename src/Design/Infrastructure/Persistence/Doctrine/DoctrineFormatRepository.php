<?php

declare(strict_types=1);

namespace App\Design\Infrastructure\Persistence\Doctrine;

use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;
use App\Product\Domain\Category;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineFormatRepository implements FormatRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Format $entity): void
    {
        $this->entityManager->persist($entity);
    }

    public function remove(Format $format): void
    {
        $this->entityManager->remove($format);
    }

    public function get(Ulid $id): Format
    {
        return $this->scope->get(Format::class, $id, 'format');
    }

    public function findByName(string $name): ?Format
    {
        return $this->scope->namedIgnoringCase(Format::class, $name);
    }

    public function ofCategory(Category $category): array
    {
        return $this->scope->findBy(Format::class, ['category' => $category], ['name' => 'ASC', 'id' => 'ASC']);
    }

    public function all(): array
    {
        return $this->scope->findBy(Format::class, orderBy: ['name' => 'ASC', 'id' => 'ASC']);
    }
}
