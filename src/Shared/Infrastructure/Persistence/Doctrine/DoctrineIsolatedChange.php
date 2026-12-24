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
        $connection->beginTransaction();
        try {
            $change();
            $this->transaction->saveChanges();
        } catch (\Throwable $failure) {
            $connection->rollBack();
            if (!$failure instanceof DomainException) {
                throw $failure;
            }
            $this->entityManager->clear();
            foreach ($this->memories as $memory) {
                $memory->reset();
            }

            return $failure;
        }
        $connection->commit();

        return null;
    }
}
