<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Identity\Application\SignIn\SignInHandler;
use App\Identity\Application\Workspace\WorkspaceOpening;
use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\InvalidEmail;
use App\Identity\Domain\Exception\WorkspaceNameTaken;
use App\Identity\Domain\User;
use App\Identity\Domain\UserRepository;
use App\Reference\Domain\ReferenceFormat;
use App\Reference\Domain\ReferenceKind;
use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\SalesChannel;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\Recorded;
use App\Tests\Support\SeesWorkspaceLock;
use Doctrine\ORM\EntityManagerInterface;
use Mossyleaf\SignIn\Application\SignIn;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AccountUseCasesTest extends KernelTestCase
{
    use ActsAsUser;
    use SeesWorkspaceLock;

    protected function setUp(): void
    {
        self::openTransaction();
    }

    public function testAFirstSignInOpensTheWorkspaceOfTheInvitation(): void
    {
        $user = $this->signIn(new SignIn('account-1', 'Louis@Example.com', 'Louis', ' Atelier Mousse '));

        self::assertSame(['account-1', 'louis@example.com', 'Atelier Mousse'], [Recorded::accountIdOf($user), $user->email(), $user->workspace()->name()]);
        $main = self::getContainer()->get('doctrine')->getRepository(SalesChannel::class)->findOneBy(['workspace' => $user->workspace(), 'main' => true]);
        self::assertInstanceOf(SalesChannel::class, $main);
        self::assertSame(ChannelKind::Market, $main->kind());
        self::assertCount(\count(ReferenceKind::cases()), self::getContainer()->get('doctrine')->getRepository(ReferenceFormat::class)->findBy(['workspace' => $user->workspace()]));
    }

    public function testNewAccountsJoinTheExistingWorkspaceOfTheirInvitation(): void
    {
        $member = $this->signIn(new SignIn('account-0', 'ada@example.com', 'Ada', 'Atelier Mousse'));

        $user = $this->signIn(new SignIn('account-1', 'louis@example.com', 'Louis', 'Atelier Mousse'));

        self::assertTrue($member->workspace()->id()->equals($user->workspace()->id()));
    }

    public function testAnInvitationNamedLikeAWorkspaceNobodyInvitedNeverJoinsIt(): void
    {
        $personal = self::createMember('Louis');

        $this->expectExceptionObject(new WorkspaceNameTaken('Louis'));

        try {
            $this->signIn(new SignIn('account-1', 'louis@example.com', 'Louis', 'Louis'));
        } finally {
            self::assertCount(1, self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findBy(['workspace' => $personal->workspace()]));
        }
    }

    public function testAnOwnWorkspaceDoesNotBecomeOneAnInvitationCanJoin(): void
    {
        $fern = $this->signIn(new SignIn('account-1', 'fern@example.com', 'Fern'));

        $this->expectExceptionObject(new WorkspaceNameTaken($fern->workspace()->name()));

        $this->signIn(new SignIn('account-2', 'louis@example.com', 'Louis', 'Fern'));
    }

    public function testNewAccountsInvitedWithoutAWorkspaceOpenTheirOwn(): void
    {
        $member = self::createMember('Atelier Mousse');

        $user = $this->signIn(new SignIn('account-1', 'fern@example.com', 'Fern'));

        self::assertFalse($member->workspace()->id()->equals($user->workspace()->id()));
        self::assertSame('Fern', $user->workspace()->name());
        $main = self::getContainer()->get('doctrine')->getRepository(SalesChannel::class)->findOneBy(['workspace' => $user->workspace(), 'main' => true]);
        self::assertInstanceOf(SalesChannel::class, $main);
    }

    public function testAnOwnWorkspaceIsNamedAfterTheEmailWithoutANameAndNeverTakesAnExistingOne(): void
    {
        self::createMember('fern@example.com');
        $named = $this->signIn(new SignIn('account-1', 'fern@example.com'));
        $namesake = $this->signIn(new SignIn('account-2', 'fern2@example.com', 'fern@example.com'));

        self::assertSame(['fern@example.com (2)', 'fern@example.com (3)'], [$named->workspace()->name(), $namesake->workspace()->name()]);
    }

    public function testAnAccountWithoutEmailCannotJoin(): void
    {
        $this->expectExceptionObject(new InvalidEmail(''));

        $this->signIn(new SignIn('account-1', null));
    }

    public function testAnExistingUserIsLinkedByEmailAndKeepsTheirWorkspace(): void
    {
        $existing = self::createMemberFromBeforeAccounts('Autre atelier', 'louis@example.com');

        $user = $this->signIn(new SignIn('account-1', ' LOUIS@example.com', emailVerified: true));

        self::assertSame($existing->id()->toBase32(), $user->id()->toBase32());
        self::assertSame(['account-1', 'Autre atelier'], [Recorded::accountIdOf($user), $user->workspace()->name()]);
    }

    public function testAnUnverifiedEmailDoesNotLinkToAnExistingUser(): void
    {
        self::createMemberFromBeforeAccounts('Autre atelier', 'louis@example.com');

        $this->expectExceptionObject(new EmailAlreadyUsed('louis@example.com'));

        $this->signIn(new SignIn('account-1', 'louis@example.com'));
    }

    public function testTheAccountIsFoundAgainAfterItsEmailChanges(): void
    {
        $first = $this->signIn(new SignIn('account-1', 'louis@example.com'));

        $again = $this->signIn(new SignIn('account-1', 'lou@example.com', emailVerified: true));

        self::assertSame($first->id()->toBase32(), $again->id()->toBase32());
        self::assertSame('lou@example.com', $again->email());
    }

    public function testAnUnverifiedEmailChangeLeavesTheStoredEmail(): void
    {
        $this->signIn(new SignIn('account-1', 'louis@example.com'));

        $again = $this->signIn(new SignIn('account-1', 'lou@example.com'));

        self::assertSame('louis@example.com', $again->email());
    }

    public function testAnUnverifiedEmailDoesNotLockOutItsVerifiedOwner(): void
    {
        self::openTransaction();
        $squatter = $this->signIn(new SignIn('account-1', 'first@example.com'));
        $this->signIn(new SignIn('account-1', 'owner@example.com'));

        $owner = $this->signIn(new SignIn('account-2', 'owner@example.com', 'Owner', emailVerified: true));

        self::assertNotEquals($squatter->id(), $owner->id());
    }

    public function testAnUnverifiedFirstSignInDoesNotLockOutTheVerifiedOwnerOfItsAddress(): void
    {
        self::openTransaction();
        $squatter = $this->signIn(new SignIn('account-1', 'owner@example.com'));

        $owner = $this->signIn(new SignIn('account-2', 'owner@example.com', 'Owner', emailVerified: true));

        self::assertNotEquals($squatter->id(), $owner->id());
        self::assertSame('owner@example.com', $owner->email());
        self::assertNull($this->signIn(new SignIn('account-1', 'owner@example.com'))->email());
    }

    public function testARefusedVerifiedSignInLeavesTheUnverifiedHolderItsAddress(): void
    {
        self::openTransaction();
        $this->signIn(new SignIn('account-1', 'owner@example.com', 'Owner'));

        try {
            $this->signIn(new SignIn('account-2', 'owner@example.com', 'Owner', 'Owner', emailVerified: true));
            self::fail('The invitation named like a personal workspace must be refused.');
        } catch (WorkspaceNameTaken) {
            self::assertSame('owner@example.com', $this->signIn(new SignIn('account-1', 'owner@example.com'))->email());
        }
    }

    public function testAVerifiedAccountKeepsItsAddressAgainstANewVerifiedAccount(): void
    {
        self::openTransaction();
        $this->signIn(new SignIn('account-1', 'owner@example.com', emailVerified: true));

        $this->expectExceptionObject(new EmailAlreadyUsed('owner@example.com'));

        $this->signIn(new SignIn('account-2', 'owner@example.com', emailVerified: true));
    }

    public function testAnEmailAlreadyLinkedToAnotherAccountIsRefused(): void
    {
        $this->signIn(new SignIn('account-1', 'louis@example.com'));

        $this->expectExceptionObject(new EmailAlreadyUsed('louis@example.com'));

        $this->signIn(new SignIn('account-2', 'louis@example.com'));
    }

    public function testAnAccountCannotTakeTheEmailOfAnotherUser(): void
    {
        $this->signIn(new SignIn('account-1', 'louis@example.com', emailVerified: true));
        $this->signIn(new SignIn('account-2', 'fern@example.com'));

        $this->expectExceptionObject(new EmailAlreadyUsed('louis@example.com'));

        $this->signIn(new SignIn('account-2', 'louis@example.com', emailVerified: true));
    }

    public function testAFirstSignInHoldsTheWorkspaceItJoins(): void
    {
        $invited = self::getContainer()->get(WorkspaceOpening::class)->openForInvitation('Atelier Mousse')->id()->toRfc4122();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertTrue(self::anotherSessionCanTake($invited));

        $user = $this->signIn(new SignIn('account-1', 'louis@example.com', 'Louis', 'Atelier Mousse'));

        self::assertSame($invited, $user->workspace()->id()->toRfc4122());
        self::assertFalse(self::anotherSessionCanTake($invited));
    }

    public function testASignInOfAKnownAccountHoldsItsWorkspace(): void
    {
        $member = self::createMember('Atelier');
        $workspace = $member->workspace()->id()->toRfc4122();
        self::assertTrue(self::anotherSessionCanTake($workspace));

        $this->signIn(new SignIn((string) Recorded::accountIdOf($member), $member->email()));

        self::assertFalse(self::anotherSessionCanTake($workspace));
    }

    public function testAFirstSignInHoldsTheOwnWorkspaceItOpens(): void
    {
        $user = $this->signIn(new SignIn('account-1', 'fern@example.com', 'Fern'));

        self::assertFalse(self::anotherSessionCanTake($user->workspace()->id()->toRfc4122()));
    }

    private function signIn(SignIn $command): User
    {
        $user = self::getContainer()->get(SignInHandler::class)($command);
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(UserRepository::class)->get($user->id());
    }
}
