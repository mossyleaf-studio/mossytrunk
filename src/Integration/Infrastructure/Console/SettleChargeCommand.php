<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Console;

use App\Identity\Domain\Language;
use App\Identity\Domain\User;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Integration\Application\SettleCharge\SettleChargeHandler;
use App\Shared\Application\OwnTransaction;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

#[OwnTransaction('calls a remote service: a refreshed token is committed for real')]
#[AsCommand(name: 'app:orders:settle-charge', description: 'Records on an imported order what its service charged for the goods, as a Remise {service} line (negative when the service charged more)')]
final readonly class SettleChargeCommand
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private EntityManagerInterface $entityManager,
        private SettleChargeHandler $handler,
        private TokenStorageInterface $tokens,
        private TranslatorInterface $translator,
        private LocaleSwitcher $locales,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Reference of the order, e.g. CMD-20260418-T7ZXN4')]
        string $reference,
        #[Option(description: 'Workspace of the order')]
        string $workspace = '',
        #[Option(description: 'Print the recorded and charged amounts without writing')]
        bool $dryRun = false,
    ): int {
        $found = $this->workspaces->findByName(trim($workspace));
        $member = null === $found ? null : $this->entityManager->getRepository(User::class)->findOneBy(['workspace' => $found]);
        if (null === $member) {
            $io->error(\sprintf('No workspace named "%s" with a member.', $workspace));

            return Command::INVALID;
        }

        $this->locales->setLocale(($member->language() ?? Language::French)->value);

        $security = SecurityUser::fromUser($member);
        $this->tokens->setToken(new UsernamePasswordToken($security, 'main', $security->getRoles()));

        try {
            $settlement = ($this->handler)(trim($reference), $dryRun);
        } catch (DomainException $exception) {
            $io->error($this->translator->trans($exception->getMessage(), $exception->parameters(), 'exceptions'));

            return Command::FAILURE;
        }

        $verdict = $settlement->matches() ? 'already matches' : ($dryRun ? 'would be corrected' : 'is corrected');
        $io->writeln(\sprintf('Order %s %s: recorded %s, charged %s.', $reference, $verdict, self::format($settlement->recorded), self::format($settlement->charged)));

        return Command::SUCCESS;
    }

    private static function format(Money $money): string
    {
        return number_format($money->amount() / 100, 2, '.', '');
    }
}
