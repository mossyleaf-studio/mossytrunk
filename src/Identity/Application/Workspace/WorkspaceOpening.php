<?php

declare(strict_types=1);

namespace App\Identity\Application\Workspace;

use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceRepository;
use App\Reference\Domain\ReferenceFormat;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Reference\Domain\ReferenceKind;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Translator;
use Psr\Clock\ClockInterface;

final readonly class WorkspaceOpening
{
    public function __construct(
        private WorkspaceRepository $workspaces,
        private SalesChannelRepository $channels,
        private ReferenceFormatRepository $formats,
        private Translator $translator,
        private ClockInterface $clock,
    ) {
    }

    public function open(string $name): Workspace
    {
        $now = $this->clock->now();
        $workspace = Workspace::create($name, $now);
        $this->workspaces->add($workspace);
        $this->channels->add(SalesChannel::main($workspace, $this->translator->trans('sales.main_channel'), $now));
        foreach (ReferenceKind::cases() as $kind) {
            $this->formats->add(ReferenceFormat::standard($workspace, $kind));
        }

        return $workspace;
    }
}
