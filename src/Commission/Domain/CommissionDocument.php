<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\DocumentNotPdf;
use App\Commission\Domain\Exception\IssuedInvoiceImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'commission_document')]
#[ORM\UniqueConstraint(name: 'commission_document_commission_kind', columns: ['commission_id', 'kind'], options: ['where' => "(((kind)::text = 'quote'::text) OR (number IS NULL))"])]
class CommissionDocument
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Commission::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Commission $commission;

    #[ORM\Column(length: 16, enumType: DocumentKind::class)]
    private DocumentKind $kind;

    /** @var string|resource */
    #[ORM\Column(type: Types::BLOB)]
    private mixed $content;

    #[ORM\Column(nullable: true)]
    private ?int $number = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $issuedOn = null;

    #[ORM\Column(nullable: true)]
    private ?int $replacesNumber = null;

    private function __construct(Commission $commission, DocumentKind $kind, string $content)
    {
        $this->id = new Ulid();
        $this->commission = $commission;
        $this->kind = $kind;
        $this->replace($content);
    }

    public static function attach(Commission $commission, DocumentKind $kind, string $content): self
    {
        return new self($commission, $kind, $content);
    }

    public static function generate(Commission $commission, DocumentKind $kind, string $content, IssuedNumber $issued): self
    {
        $document = new self($commission, $kind, $content);
        $document->record($issued);

        return $document;
    }

    public function replace(string $content): void
    {
        if ($this->isIssuedInvoice()) {
            throw new IssuedInvoiceImmutable();
        }
        $this->store($content);
        $this->number = null;
        $this->issuedOn = null;
    }

    public function regenerate(string $content, IssuedNumber $issued): void
    {
        $this->replace($content);
        $this->record($issued);
    }

    public function reissue(string $content, IssuedNumber $issued): void
    {
        $this->store($content);
        $this->record($issued);
    }

    private function store(string $content): void
    {
        if (!str_starts_with($content, '%PDF-')) {
            throw new DocumentNotPdf();
        }

        $this->content = $content;
    }

    private function isIssuedInvoice(): bool
    {
        return DocumentKind::Invoice === $this->kind && null !== $this->number;
    }

    public function content(): string
    {
        return \is_string($this->content) ? $this->content : (string) stream_get_contents($this->content, offset: 0);
    }

    public function commission(): Commission
    {
        return $this->commission;
    }

    public function number(): ?int
    {
        return $this->number;
    }

    public function issuedOn(): ?\DateTimeImmutable
    {
        return $this->issuedOn;
    }

    public function replacesNumber(): ?int
    {
        return $this->replacesNumber;
    }

    private function record(IssuedNumber $issued): void
    {
        $this->number = $issued->number;
        $this->issuedOn = $issued->on;
        $this->replacesNumber = $issued->replaces;
    }
}
