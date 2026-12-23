<?php

declare(strict_types=1);

namespace App\Product\Infrastructure\Persistence\Doctrine;

use App\Product\Domain\Category;
use App\Product\Domain\CategoryRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineCategoryRepository implements CategoryRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Category $category): void
    {
        $this->entityManager->persist($category);
    }

    public function remove(Category $category): void
    {
        $this->entityManager->remove($category);
    }

    public function get(Ulid $id): Category
    {
        return $this->scope->get(Category::class, $id, 'category');
    }

    public function findByName(string $name): ?Category
    {
        return $this->scope->namedIgnoringCase(Category::class, $name);
    }

    public function codeExists(string $code): bool
    {
        return null !== $this->scope->findOneBy(Category::class, ['code' => $code]);
    }

    public function all(): array
    {
        return $this->scope->findBy(Category::class, orderBy: ['name' => 'ASC', 'id' => 'ASC']);
    }
}
