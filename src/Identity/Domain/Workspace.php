<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\EmptyWorkspaceName;
use App\Shared\Domain\DeclarationPeriodicity;
use App\Shared\Domain\YearlyContributionRates;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'workspace')]
class Workspace
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\Column(length: 100, unique: true)]
    private string $name;

    #[ORM\Column(length: 16, enumType: DeclarationPeriodicity::class, options: ['default' => 'monthly'])]
    private DeclarationPeriodicity $declarationPeriodicity = DeclarationPeriodicity::Monthly;

    #[ORM\Column(type: 'yearly_contribution_rates', options: ['default' => '[]'])]
    private YearlyContributionRates $contributionRates;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(options: ['default' => false])]
    private bool $invited;

    private function __construct(Ulid $id, string $name, \DateTimeImmutable $now, bool $invited)
    {
        $this->id = $id;
        $this->createdAt = $now;
        $this->invited = $invited;
        $this->contributionRates = YearlyContributionRates::none();
        $this->rename($name);
    }

    public static function create(string $name, \DateTimeImmutable $now): self
    {
        return new self(new Ulid(), $name, $now, false);
    }

    public static function openForInvitation(string $name, \DateTimeImmutable $now): self
    {
        return new self(new Ulid(), $name, $now, true);
    }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ('' === $name) {
            throw new EmptyWorkspaceName();
        }

        $this->name = $name;
    }

    public function declareEvery(DeclarationPeriodicity $periodicity): void
    {
        $this->declarationPeriodicity = $periodicity;
    }

    public function declarationPeriodicity(): DeclarationPeriodicity
    {
        return $this->declarationPeriodicity;
    }

    public function contributeAt(YearlyContributionRates $rates): void
    {
        $this->contributionRates = $rates;
    }

    public function contributionRates(): YearlyContributionRates
    {
        return $this->contributionRates;
    }

    public function isInvited(): bool
    {
        return $this->invited;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }
}
