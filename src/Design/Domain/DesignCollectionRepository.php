<?php

declare(strict_types=1);

namespace App\Design\Domain;

use Symfony\Component\Uid\Ulid;

interface DesignCollectionRepository
{
    public function add(DesignCollection $entity): void;

    public function remove(DesignCollection $collection): void;

    public function get(Ulid $id): DesignCollection;

    /**
     * @param list<Ulid> $ids
     *
     * @return array<string, DesignCollection>
     */
    public function findByIds(array $ids): array;

    /**
     * @return list<DesignCollection>
     */
    public function all(): array;

    /**
     * @return array<string, DesignCollection>
     */
    public function byProduct(): array;
}
