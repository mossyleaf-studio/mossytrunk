<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Monitoring;

use Doctrine\DBAL\Exception as DbalException;
use Sentry\Event;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

final readonly class ExceptionMessageScrubber
{
    public function __invoke(Event $event, ?\Throwable $exception): void
    {
        if (!$this->carriesRemoteData($exception)) {
            return;
        }

        foreach ($event->getExceptions() as $bag) {
            $bag->setValue($bag->getType());
        }
    }

    private function carriesRemoteData(?\Throwable $exception): bool
    {
        for ($cause = $exception; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof DbalException || $cause instanceof HttpClientException) {
                return true;
            }
        }

        return false;
    }
}
