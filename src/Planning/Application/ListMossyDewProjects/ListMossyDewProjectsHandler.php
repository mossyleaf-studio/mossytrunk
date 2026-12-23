<?php

declare(strict_types=1);

namespace App\Planning\Application\ListMossyDewProjects;

use App\Planning\Application\MossyDew\MossyDewAccount;
use App\Planning\Application\MossyDew\RemoteProject;
use App\Planning\Application\MossyDew\TokenVault;
use App\Planning\Domain\MossyDewLinkRepository;
use Symfony\Component\Uid\Ulid;

final readonly class ListMossyDewProjectsHandler
{
    public function __construct(
        private MossyDewLinkRepository $links,
        private TokenVault $vault,
        private MossyDewAccount $account,
    ) {
    }

    /**
     * @return list<RemoteProject>
     */
    public function __invoke(Ulid $userId): array
    {
        $link = $this->links->ofUser($userId);

        return null === $link ? [] : $this->account->projects($this->vault->open($link));
    }
}
