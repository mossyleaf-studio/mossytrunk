<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Console;

use App\Identity\Infrastructure\Console\ConsoleSignIn;
use App\Integration\Application\CataloguePublication;
use App\Integration\Application\Exception\PublicationInProgress;
use App\Shared\Application\OwnTransaction;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Exception\DomainException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

#[OwnTransaction('reads and publishes through a remote service: each write phase is atomic, and no transaction is held across the remote calls')]
#[AsCommand(name: 'app:catalogue:publish', description: 'Imports the sales of a service, then publishes the catalogue with its stock to it; nothing is published while an unreadable order has no id')]
final readonly class PublishCatalogueCommand
{
    public function __construct(
        private ConsoleSignIn $signIn,
        private CataloguePublication $publication,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Service the catalogue is published to, e.g. website')]
        string $service,
        #[Option(description: 'Workspace whose catalogue is published')]
        string $workspace = '',
    ): int {
        $failed = \sprintf('Catalogue publication to "%s" for workspace "%s" failed: ', $service, $workspace);
        try {
            if (!$this->signIn->asMemberOf($workspace)) {
                $this->report($io, $failed.'no workspace of that name with a member.');

                return Command::INVALID;
            }
            ['sales' => $sales, 'catalogue' => $catalogue] = ($this->publication)($service, requireNamedOrders: true);
        } catch (PublicationInProgress $inProgress) {
            $io->note($this->translated($inProgress));

            return Command::SUCCESS;
        } catch (DomainException $refusal) {
            $this->report($io, $failed.$this->translated($refusal));

            return Command::FAILURE;
        } catch (\Throwable $failure) {
            $this->report($io, $failed.$failure::class, ['exception' => $failure]);

            return Command::FAILURE;
        }

        $io->success(\sprintf('%s: %d products sent (%d new, %d updated, %d withdrawn), %d orders imported.', $catalogue->label, $catalogue->products, $catalogue->created, $catalogue->updated, $catalogue->retired, $sales->ordersImported));
        if ([] !== $sales->leftOut) {
            $io->warning(\sprintf('%d orders not imported, their units stay off sale: %s', \count($sales->leftOut), implode(', ', $sales->leftOut)));
        }

        foreach ($sales->refused as $sale) {
            $io->warning(\sprintf('%s (%s) refused: %s', $sale->reference, BusinessTime::day($sale->placedAt), $this->translated($sale->refusal)));
        }

        return Command::SUCCESS;
    }

    /**
     * @param array<string, \Throwable> $context
     */
    private function report(SymfonyStyle $io, string $message, array $context = []): void
    {
        $this->logger->error($message, $context);
        $io->error($message);
    }

    private function translated(DomainException $exception): string
    {
        return $this->translator->trans($exception->getMessage(), $exception->parameters(), 'exceptions');
    }
}
