<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\ForgottenWithRefusal;
use App\Shared\Application\IsolatedChange;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Exception\DomainException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class DoctrineIsolatedChange implements IsolatedChange
{
    private const string SAVEPOINT = 'isolated_change';

    /**
     * @param iterable<ForgottenWithRefusal> $memories
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Transaction $transaction,
        #[AutowireIterator('app.forgotten_with_refusal')]
        private iterable $memories,
    ) {
    }

    public function attempt(callable $change): ?DomainException
    {
        $connection = $this->entityManager->getConnection();
        $connection->createSavepoint(self::SAVEPOINT);
        try {
            $change();
            $this->transaction->saveChanges();
        } catch (\Throwable $failure) {
            $connection->rollbackSavepoint(self::SAVEPOINT);
            $connection->releaseSavepoint(self::SAVEPOINT);
            if (!$failure instanceof DomainException) {
                throw $failure;
            }
            $this->forgetHeld();

            return $failure;
        }
        $connection->releaseSavepoint(self::SAVEPOINT);

        return null;
    }

    public function forgetHeld(): void
    {
        $this->entityManager->clear();
        foreach ($this->memories as $memory) {
            $memory->reset();
        }
    }
}
