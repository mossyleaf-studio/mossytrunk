<?php

declare(strict_types=1);

namespace App\Reference\Infrastructure\Persistence\Doctrine;

use App\Reference\Domain\ReferenceFormat;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Reference\Domain\ReferenceKind;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineReferenceFormatRepository implements ReferenceFormatRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function of(ReferenceKind $kind): ReferenceFormat
    {
        $format = $this->stored($kind);
        if (null !== $format) {
            return $format;
        }
        $format = ReferenceFormat::standard($this->scope->workspace(), $kind);
        $this->entityManager->persist($format);

        return $format;
    }

    public function shown(ReferenceKind $kind): ReferenceFormat
    {
        return $this->stored($kind) ?? ReferenceFormat::standard($this->scope->workspace(), $kind);
    }

    public function add(ReferenceFormat $format): void
    {
        $this->entityManager->persist($format);
    }

    private function known(ReferenceKind $kind): ?ReferenceFormat
    {
        $workspace = $this->scope->workspace();
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[ReferenceFormat::class] ?? [] as $format) {
            if ($format instanceof ReferenceFormat && $format->isFor($workspace, $kind)) {
                return $format;
            }
        }

        return null;
    }

    private function stored(ReferenceKind $kind): ?ReferenceFormat
    {
        return $this->known($kind) ?? $this->scope->findOneBy(ReferenceFormat::class, ['kind' => $kind]);
    }
}
