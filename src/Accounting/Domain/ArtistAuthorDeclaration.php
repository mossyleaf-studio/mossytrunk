<?php

declare(strict_types=1);

namespace App\Accounting\Domain;

use App\Accounting\Domain\Exception\DeclarationYearNotOver;
use App\Identity\Domain\Workspace;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'artist_author_declaration')]
#[ORM\UniqueConstraint(name: 'artist_author_declaration_workspace_year', columns: ['workspace_id', 'year'])]
class ArtistAuthorDeclaration
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column]
    private int $year;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'income_')]
    private Money $income;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $declaredAt;

    private function __construct(Workspace $workspace, int $year, Money $income, \DateTimeImmutable $declaredAt)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->year = $year;
        $this->declare($income, $declaredAt);
    }

    public static function record(Workspace $workspace, int $year, Money $income, \DateTimeImmutable $declaredAt): self
    {
        return new self($workspace, $year, $income, $declaredAt);
    }

    public static function isOver(int $year, \DateTimeImmutable $today): bool
    {
        return $year < DateRange::yearOf($today);
    }

    public function declare(Money $income, \DateTimeImmutable $declaredAt): void
    {
        if (!self::isOver($this->year, $declaredAt)) {
            throw new DeclarationYearNotOver($this->year);
        }

        $this->income = $income;
        $this->declaredAt = $declaredAt;
    }

    public function year(): int
    {
        return $this->year;
    }

    public function income(): Money
    {
        return $this->income;
    }

    public function declaredAt(): \DateTimeImmutable
    {
        return $this->declaredAt;
    }
}
