<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use Symfony\Component\Uid\Ulid;

interface ReleaseRepository
{
    public function add(Release $release): void;

    public function remove(Release $release): void;

    public function get(Ulid $id): Release;

    public function find(Ulid $id): ?Release;

    public function ofCollection(Ulid $collectionId): ?Release;

    public function ofDesign(Ulid $designId): ?Release;

    /**
     * @return list<Release>
     */
    public function all(): array;

    /**
     * @return list<Release>
     */
    public function ofEvent(Ulid $eventId): array;
}
