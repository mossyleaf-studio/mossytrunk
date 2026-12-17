<?php

declare(strict_types=1);

namespace App\Order\Infrastructure\Console;

use App\Identity\Domain\UserRepository;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Order\Application\CoverRuleDiscounts\CoverRuleDiscountsHandler;
use App\Shared\Application\AtomicChange;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[AsCommand(name: 'app:orders:cover-rule-discounts', description: 'Shares the rule discounts recorded before they kept their units between the lines they cover, in the workspace of the given user')]
final readonly class CoverRuleDiscountsCommand
{
    public function __construct(
        private UserRepository $users,
        private TokenStorageInterface $tokens,
        private CoverRuleDiscountsHandler $handler,
        private AtomicChange $atomic,
    ) {
    }

    public function __invoke(OutputInterface $output, #[Argument('Email of a member of the workspace')] string $email): int
    {
        $user = $this->users->findByEmail($email);
        if (null === $user) {
            $output->writeln(\sprintf('No user with the email %s.', $email));

            return Command::FAILURE;
        }

        $member = SecurityUser::fromUser($user);
        $this->tokens->setToken(new UsernamePasswordToken($member, 'main', $member->getRoles()));
        $output->writeln(\sprintf('%d orders now share their rule discounts between the lines they cover.', $this->atomic->apply(fn (): int => ($this->handler)())));

        return Command::SUCCESS;
    }
}
