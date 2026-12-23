<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

interface MossyDewAccount
{
    /**
     * @return list<RemoteProject>
     */
    public function projects(string $token): array;

    public function changes(string $token, ?string $since): RemoteChanges;
}
