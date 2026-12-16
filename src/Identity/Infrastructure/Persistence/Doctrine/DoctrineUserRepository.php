<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\User;
use App\Identity\Domain\UserRepository;
use App\Shared\Domain\Exception\NotFound;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineUserRepository implements UserRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function add(User $user): void
    {
        $this->entityManager->persist($user);
    }

    public function get(Ulid $id): User
    {
        return $this->entityManager->find(User::class, $id) ?? throw new NotFound('user', (string) $id);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->entityManager->getRepository(User::class)->findOneBy(['email' => mb_strtolower(trim($email))]);
    }

    public function findByAccountId(string $accountId): ?User
    {
        return $this->entityManager->getRepository(User::class)->findOneBy(['accountId' => $accountId]);
    }
}
