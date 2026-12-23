<?php

declare(strict_types=1);

namespace App\Planning\Application\GetMossyDewLink;

use App\Planning\Domain\MossyDewLinkRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetMossyDewLinkHandler
{
    public function __construct(private MossyDewLinkRepository $links)
    {
    }

    public function __invoke(Ulid $userId): MossyDewLinkView
    {
        return MossyDewLinkView::of($this->links->ofUser($userId));
    }
}
