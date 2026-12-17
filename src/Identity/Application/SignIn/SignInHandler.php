<?php

declare(strict_types=1);

namespace App\Identity\Application\SignIn;

use App\Identity\Application\Workspace\WorkspaceOpening;
use App\Identity\Domain\Email;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Exception\WorkspaceNameTaken;
use App\Identity\Domain\User;
use App\Identity\Domain\UserRepository;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;

final readonly class SignInHandler
{
    private const int OWN_WORKSPACE_NAME_LENGTH = 90;

    public function __construct(
        private UserRepository $users,
        private WorkspaceRepository $workspaces,
        private WorkspaceOpening $opening,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(SignIn $command): User
    {
        $this->releaseUnverifiedHolder($command);
        $user = $this->users->findByAccountId($command->accountId) ?? $this->linkByEmail($command) ?? $this->join($command);
        if ($command->emailVerified && null !== $command->email) {
            $this->followEmail($user, $command->email);
        }
        $this->transaction->commit();

        return $user;
    }

    private function releaseUnverifiedHolder(SignIn $command): void
    {
        if (!$command->emailVerified || null === $command->email) {
            return;
        }

        $holder = $this->users->findByEmail(Email::of($command->email)->value);
        if (null !== $holder && $holder->holdsUnverifiedEmailOfAnotherAccount($command->accountId)) {
            $holder->releaseEmail();
            $this->transaction->commit();
        }
    }

    private function linkByEmail(SignIn $command): ?User
    {
        if (null === $command->email) {
            return null;
        }

        $address = Email::of($command->email)->value;
        $user = $this->users->findByEmail($address);
        if (null === $user) {
            return null;
        }
        if (!$command->emailVerified) {
            throw new EmailAlreadyUsed($address);
        }
        $user->linkAccount($command->accountId);

        return $user;
    }

    private function join(SignIn $command): User
    {
        $email = Email::of($command->email ?? throw new InvalidEmail(''));
        $user = User::join($command->accountId, $email, $this->workspaceToJoin($command, $email->value), $this->clock->now());
        $this->users->add($user);

        return $user;
    }

    private function workspaceToJoin(SignIn $command, string $email): Workspace
    {
        $invited = trim($command->workspace ?? '');
        if ('' !== $invited) {
            return $this->workspaces->findInvitedByName($invited) ?? $this->openInvited($invited);
        }

        $base = mb_substr(trim($command->name ?? '') ?: $email, 0, self::OWN_WORKSPACE_NAME_LENGTH);
        $name = $base;
        for ($rank = 2; $this->workspaces->nameTaken($name); ++$rank) {
            $name = \sprintf('%s (%d)', $base, $rank);
        }

        return $this->opening->open($name);
    }

    private function openInvited(string $name): Workspace
    {
        if ($this->workspaces->nameTaken($name)) {
            throw new WorkspaceNameTaken($name);
        }

        return $this->opening->openForInvitation($name);
    }

    private function followEmail(User $user, string $address): void
    {
        $email = Email::of($address);
        $holder = $this->users->findByEmail($email->value);
        if (null !== $holder && $holder !== $user) {
            throw new EmailAlreadyUsed($email->value);
        }
        $user->changeEmail($email);
    }
}
