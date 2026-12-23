<?php

declare(strict_types=1);

namespace App\Identity\Application\SignIn;

use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\User;
use App\Identity\Domain\UserRepository;
use App\Identity\Domain\Workspace;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\Transaction;
use Mossyleaf\SignIn\Application\SignIn;
use Psr\Clock\ClockInterface;

final readonly class SignInHandler
{
    public function __construct(
        private UserRepository $users,
        private JoinableWorkspace $joinable,
        private ClockInterface $clock,
        private AtomicChange $atomically,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(SignIn $command): User
    {
        $user = $this->users->findByAccountId($command->accountId) ?? $this->linkByEmail($command);
        $workspace = $user?->workspace() ?? $this->joinable->workspaceFor($command, $this->emailToJoin($command)->value);

        return $this->atomically->apply(function () use ($command, $user, $workspace): User {
            $user ??= $this->join($command, $workspace);
            if ($command->emailVerified && null !== $command->email) {
                $this->followEmail($user, $command->accountId, $command->email);
            }
            $this->transaction->saveChanges();

            return $user;
        }, $workspace->id());
    }

    private function releaseUnverifiedHolder(string $accountId, Email $email): void
    {
        $holder = $this->users->findByEmail($email->value);
        if (null !== $holder && $holder->holdsUnverifiedEmailOfAnotherAccount($accountId)) {
            $holder->releaseEmail();
            $this->transaction->saveChanges();
        }
    }

    private function linkByEmail(SignIn $command): ?User
    {
        if (null === $command->email) {
            return null;
        }

        $address = Email::of($command->email)->value;
        $user = $this->users->findByEmail($address);
        if (null === $user || ($command->emailVerified && $user->holdsUnverifiedEmailOfAnotherAccount($command->accountId))) {
            return null;
        }
        if (!$command->emailVerified) {
            throw new EmailAlreadyUsed($address);
        }
        $user->linkAccount($command->accountId);

        return $user;
    }

    private function emailToJoin(SignIn $command): Email
    {
        return Email::of($command->email ?? throw new InvalidEmail(''));
    }

    private function join(SignIn $command, Workspace $workspace): User
    {
        $email = $this->emailToJoin($command);
        if ($command->emailVerified) {
            $this->releaseUnverifiedHolder($command->accountId, $email);
        }
        $user = User::join($command->accountId, $email, $workspace, $this->clock->now());
        $this->users->add($user);

        return $user;
    }

    private function followEmail(User $user, string $accountId, string $address): void
    {
        $email = Email::of($address);
        $this->releaseUnverifiedHolder($accountId, $email);
        $holder = $this->users->findByEmail($email->value);
        if (null !== $holder && $holder !== $user) {
            throw new EmailAlreadyUsed($email->value);
        }
        $user->changeEmail($email);
    }
}
