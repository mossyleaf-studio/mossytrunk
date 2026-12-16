<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Doctrine;

use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineSalesChannelRepository implements SalesChannelRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(SalesChannel $channel): void
    {
        $this->entityManager->persist($channel);
    }

    public function remove(SalesChannel $channel): void
    {
        $this->entityManager->remove($channel);
    }

    public function get(Ulid $id): SalesChannel
    {
        $channel = $this->entityManager->find(SalesChannel::class, $id);

        return null !== $channel && $channel->workspace()->id()->equals($this->scope->workspace()->id()) ? $channel : throw new NotFound('sales_channel', (string) $id);
    }

    public function linkedTo(string $service): ?SalesChannel
    {
        return $this->scope->findOneBy(SalesChannel::class, ['service' => $service]);
    }

    public function main(): SalesChannel
    {
        return $this->scope->findOneBy(SalesChannel::class, ['main' => true]) ?? throw new NotFound('sales_channel', 'main');
    }

    public function all(): array
    {
        return $this->scope->findBy(SalesChannel::class, orderBy: ['main' => 'DESC', 'name' => 'ASC']);
    }
}
