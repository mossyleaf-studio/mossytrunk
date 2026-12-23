<?php

declare(strict_types=1);

namespace App\Planning\Domain;

interface SyncedTaskRepository
{
    public function add(SyncedTask $task): void;

    public function remove(SyncedTask $task): void;

    /**
     * @return list<SyncedTask>
     */
    public function ofLink(MossyDewLink $link): array;
}
