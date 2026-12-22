<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\InvalidFirstInvoiceNumber;
use App\Commission\Domain\Exception\InvoiceNumberingStarted;
use App\Identity\Domain\Workspace;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'document_settings')]
#[ORM\UniqueConstraint(name: 'document_settings_workspace', columns: ['workspace_id'])]
class DocumentSettings
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Embedded(class: SellerDetails::class, columnPrefix: 'seller_')]
    private SellerDetails $seller;

    #[ORM\Column(options: ['default' => 1])]
    private int $firstInvoiceNumber = 1;

    #[ORM\Column(nullable: true)]
    private ?int $lastInvoiceNumber = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $lastQuoteNumber = 0;

    private function __construct(Workspace $workspace)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->seller = new SellerDetails();
    }

    public static function of(Workspace $workspace): self
    {
        return new self($workspace);
    }

    public function define(SellerDetails $seller, int $firstInvoiceNumber): void
    {
        if ($firstInvoiceNumber < 1) {
            throw new InvalidFirstInvoiceNumber();
        }
        if (null !== $this->lastInvoiceNumber && $firstInvoiceNumber !== $this->firstInvoiceNumber) {
            throw new InvoiceNumberingStarted();
        }

        $this->seller = $seller;
        $this->firstInvoiceNumber = $firstInvoiceNumber;
    }

    public function takeNumber(DocumentKind $kind): int
    {
        if (DocumentKind::Quote === $kind) {
            return ++$this->lastQuoteNumber;
        }

        return $this->lastInvoiceNumber = null === $this->lastInvoiceNumber ? $this->firstInvoiceNumber : $this->lastInvoiceNumber + 1;
    }

    public function seller(): SellerDetails
    {
        return $this->seller;
    }

    public function firstInvoiceNumber(): int
    {
        return $this->firstInvoiceNumber;
    }

    public function hasIssuedInvoice(): bool
    {
        return null !== $this->lastInvoiceNumber;
    }
}
