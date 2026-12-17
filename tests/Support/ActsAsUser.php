<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\Email;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Sales\Domain\SalesChannel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Uid\Ulid;

trait ActsAsUser
{
    protected static function createMember(string $workspaceName = 'Atelier', ?string $email = null): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $workspace = $entityManager->getRepository(Workspace::class)->findOneBy(['name' => $workspaceName]);
        if (null === $workspace) {
            $workspace = Workspace::create($workspaceName, TestMoment::get());
            $entityManager->persist(SalesChannel::main($workspace, 'Marchés', TestMoment::get()));
        }
        $id = strtolower((string) new Ulid());
        $user = User::join($id, Email::of($email ?? \sprintf('%s@mossytrunk.test', $id)), $workspace, TestMoment::get());
        $entityManager->persist($workspace);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    protected static function createMemberFromBeforeAccounts(string $workspaceName, string $email): User
    {
        $user = self::createMember($workspaceName, $email);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->executeStatement('UPDATE app_user SET account_id = NULL WHERE id = ?', [$user->id()->toRfc4122()]);
        $entityManager->clear();

        return $user;
    }

    protected static function actAs(User $user): void
    {
        $securityUser = SecurityUser::fromUser($user);
        self::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($securityUser, 'main', $securityUser->getRoles()));
        self::openTransaction();
    }

    protected static function openTransaction(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection->isTransactionActive()) {
            $connection->beginTransaction();
        }
    }

    protected static function actAsMemberOf(string $workspaceName = 'Atelier'): User
    {
        $user = self::createMember($workspaceName);
        self::actAs($user);

        return $user;
    }
}
