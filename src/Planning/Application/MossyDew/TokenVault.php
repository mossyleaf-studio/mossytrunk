<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Identity\Domain\Workspace;
use App\Planning\Domain\MossyDewLink;
use Symfony\Component\Uid\Ulid;

interface TokenVault
{
    public function seal(string $token, Workspace $workspace, Ulid $userId): string;

    public function open(MossyDewLink $link): string;
}
