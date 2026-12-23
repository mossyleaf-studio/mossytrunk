<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Application\MossyDew\Exception\MossyDewFailure;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\SyncFailure;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class SyncAttempt
{
    public function __construct(
        private SyncRecord $record,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param callable(MossyDewLink): void $step
     */
    public function __invoke(MossyDewLink $link, callable $step): bool
    {
        try {
            $step($link);

            return true;
        } catch (MossyDewFailure $failure) {
            $this->failed($link, $failure->kind());
        } catch (\Throwable $error) {
            $this->logger->error('The MossyDew sync of a user failed.', ['exception' => $error]);
            $this->failed($link, SyncFailure::Failed);
        }

        return false;
    }

    public function succeeded(MossyDewLink $link): void
    {
        $this->record->save(fn () => $link->synced($this->clock->now()));
    }

    private function failed(MossyDewLink $link, SyncFailure $failure): void
    {
        $this->record->save(static fn () => $link->failed($failure));
    }
}
