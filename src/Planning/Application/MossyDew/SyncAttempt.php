<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Application\MossyDew\Exception\MossyDewFailure;
use App\Planning\Application\MossyDew\Exception\MossyDewLinkGone;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Planning\Domain\SyncFailure;
use App\Shared\Application\LoadedAggregates;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class SyncAttempt
{
    public function __construct(
        private SyncRecord $record,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private MossyDewLinkRepository $links,
        private LoadedAggregates $loaded,
    ) {
    }

    /**
     * @param callable(MossyDewLink): void $step
     */
    public function __invoke(Ulid $linkId, callable $step): bool
    {
        $link = $this->links->find($linkId);
        if (null === $link) {
            return false;
        }

        try {
            $step($link);

            return true;
        } catch (MossyDewLinkGone) {
            return false;
        } catch (MossyDewFailure $failure) {
            $this->failed($linkId, $failure->kind());
        } catch (\Throwable $error) {
            $this->logger->error('The MossyDew sync of a user failed.', ['exception' => $error]);
            $this->failed($linkId, SyncFailure::Failed);
        }

        return false;
    }

    public function succeeded(MossyDewLink $link): void
    {
        $this->record->save(fn () => $link->synced($this->clock->now()));
    }

    private function failed(Ulid $linkId, SyncFailure $failure): void
    {
        $this->loaded->forget();
        $link = $this->links->find($linkId);
        if (null !== $link) {
            $this->record->save(static fn () => $link->failed($failure));
        }
    }
}
