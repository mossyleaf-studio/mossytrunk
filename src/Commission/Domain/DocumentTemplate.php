<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Identity\Domain\Workspace;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'document_template')]
#[ORM\UniqueConstraint(name: 'document_template_workspace_kind', columns: ['workspace_id', 'kind'])]
class DocumentTemplate
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 16, enumType: DocumentKind::class)]
    private DocumentKind $kind;

    /** @var string|resource */
    #[ORM\Column(type: Types::BLOB)]
    private mixed $content;

    public function __construct(Workspace $workspace, DocumentKind $kind, string $content)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->kind = $kind;
        $this->content = $content;
    }

    public function replace(string $content): void
    {
        $this->content = $content;
    }

    public function content(): string
    {
        return \is_string($this->content) ? $this->content : (string) stream_get_contents($this->content, offset: 0);
    }
}
