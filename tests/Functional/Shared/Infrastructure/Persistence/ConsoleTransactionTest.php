<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Identity\Domain\User;
use App\Shared\Application\OwnTransaction;
use App\Shared\Application\Transaction;
use App\Shared\Infrastructure\Persistence\Doctrine\ConsoleTransaction;
use App\Tests\Support\ActsAsUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

final class ConsoleTransactionTest extends KernelTestCase
{
    use ActsAsUser;

    private Connection $connection;
    private ConsoleTransaction $listener;
    private User $member;
    private Command $command;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = self::getContainer()->get(Connection::class);
        $this->member = self::createMember();
        $this->command = new Command('app:orders:something');
        $this->listener = new ConsoleTransaction($this->connection, self::getContainer()->get(Transaction::class));
    }

    public function testACommandThatSucceedsCommitsWhatItWrote(): void
    {
        $this->begin($this->command);
        $this->write();

        $this->listener->finish(new ConsoleTerminateEvent($this->command, new ArrayInput([]), new NullOutput(), Command::SUCCESS));

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame('changed@mossytrunk.test', $this->email());
    }

    public function testAnErrorRollsBackWhatTheCommandWrote(): void
    {
        $this->begin($this->command);
        $this->write();

        $this->listener->abandon(new ConsoleErrorEvent(new ArrayInput([]), new NullOutput(), new \RuntimeException('boom'), $this->command));
        $this->listener->finish(new ConsoleTerminateEvent($this->command, new ArrayInput([]), new NullOutput(), Command::FAILURE));

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame($this->member->email(), $this->email());
    }

    public function testANonZeroExitCodeRollsBack(): void
    {
        $this->begin($this->command);
        $this->write();

        $this->listener->finish(new ConsoleTerminateEvent($this->command, new ArrayInput([]), new NullOutput(), Command::INVALID));

        self::assertSame($this->member->email(), $this->email());
    }

    public function testACommitThatFailsIsRolledBackAndRaised(): void
    {
        $failing = new class implements Transaction {
            public function saveChanges(): void
            {
                throw new \RuntimeException('flush failed');
            }
        };
        $listener = new ConsoleTransaction($this->connection, $failing);
        $listener->begin(new ConsoleCommandEvent($this->command, new ArrayInput([]), new NullOutput()));
        $this->write();

        try {
            $listener->finish(new ConsoleTerminateEvent($this->command, new ArrayInput([]), new NullOutput(), Command::SUCCESS));
            self::fail('The commit failure should be raised.');
        } catch (\RuntimeException $failure) {
            self::assertSame('flush failed', $failure->getMessage());
        }

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame($this->member->email(), $this->email());
    }

    public function testOtherCommandsOpenNoTransaction(): void
    {
        $this->begin(new Command('cache:clear'));

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testACommandCarryingOwnTransactionOpensNone(): void
    {
        $this->begin(new #[OwnTransaction('remote calls')] class('app:orders:remote') extends Command {
        });

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testTheCommandsManagingTheirOwnTransactionOpenNone(): void
    {
        $application = new Application(self::$kernel ?? self::bootKernel());
        foreach (['app:encryption:generate-key', 'app:etsy:receipt', 'app:orders:settle-charge', 'app:sumup:transaction'] as $name) {
            $command = $application->find($name);
            $this->begin($command instanceof LazyCommand ? $command->getCommand() : $command);
            self::assertFalse($this->connection->isTransactionActive(), $name);
        }
    }

    public function testAnInvokableAppCommandOpensOne(): void
    {
        $command = (new Application(self::$kernel ?? self::bootKernel()))->find('app:orders:cover-rule-discounts');
        $this->begin($command instanceof LazyCommand ? $command->getCommand() : $command);

        self::assertTrue($this->connection->isTransactionActive());
        $this->listener->abandon(new ConsoleErrorEvent(new ArrayInput([]), new NullOutput(), new \RuntimeException('stop'), $this->command));
    }

    private function begin(Command $command): void
    {
        $this->listener->begin(new ConsoleCommandEvent($command, new ArrayInput([]), new NullOutput()));
    }

    private function write(): void
    {
        $this->connection->executeStatement('UPDATE app_user SET email = ? WHERE id = ?', ['changed@mossytrunk.test', $this->member->id()->toRfc4122()]);
    }

    private function email(): string
    {
        $email = $this->connection->fetchOne('SELECT email FROM app_user WHERE id = ?', [$this->member->id()->toRfc4122()]);

        return \is_string($email) ? $email : '';
    }
}
