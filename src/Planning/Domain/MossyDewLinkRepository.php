<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use Symfony\Component\Uid\Ulid;

interface MossyDewLinkRepository
{
    public function add(MossyDewLink $link): void;

    public function remove(MossyDewLink $link): void;

    public function ofUser(Ulid $userId): ?MossyDewLink;

    public function find(Ulid $id): ?MossyDewLink;

    /**
     * @return list<MossyDewLink>
     */
    public function syncing(): array;
}
