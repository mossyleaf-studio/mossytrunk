<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\DocumentNotPdf;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'commission_document')]
#[ORM\UniqueConstraint(name: 'commission_document_commission_kind', columns: ['commission_id', 'kind'])]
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

    public function replace(string $content): void
    {
        if (!str_starts_with($content, '%PDF-')) {
            throw new DocumentNotPdf();
        }

        $this->content = $content;
    }

    public function content(): string
    {
        return \is_string($this->content) ? $this->content : (string) stream_get_contents($this->content, offset: 0);
    }

    public function commission(): Commission
    {
        return $this->commission;
    }
}
