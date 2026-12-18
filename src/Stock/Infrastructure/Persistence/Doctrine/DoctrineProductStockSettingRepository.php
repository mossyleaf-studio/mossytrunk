<?php

declare(strict_types=1);

namespace App\Stock\Infrastructure\Persistence\Doctrine;

use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use App\Stock\Domain\ProductStockSetting;
use App\Stock\Domain\ProductStockSettingRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineProductStockSettingRepository implements ProductStockSettingRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(ProductStockSetting $setting): void
    {
        $this->entityManager->persist($setting);
    }

    public function ofProducts(array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        return $this->indexed($this->settings()
            ->andWhere('s.productId IN (:products)')
            ->setParameter('products', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds), ArrayParameterType::STRING));
    }

    public function byProduct(): array
    {
        return $this->indexed($this->settings());
    }

    private function settings(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('s')->from(ProductStockSetting::class, 's'), 's');
    }

    /**
     * @return array<string, ProductStockSetting>
     */
    private function indexed(QueryBuilder $query): array
    {
        /** @var list<ProductStockSetting> $found */
        $found = $query->getQuery()->getResult();
        $settings = [];
        foreach ($found as $setting) {
            $settings[(string) $setting->productId()] = $setting;
        }

        return $settings;
    }
}
