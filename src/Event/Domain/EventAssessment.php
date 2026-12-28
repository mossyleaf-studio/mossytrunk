<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\NegativeEventFigure;
use App\Shared\Domain\OptionalText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class EventAssessment
{
    private function __construct(
        #[ORM\Column]
        public int $priority,
        #[ORM\Column(nullable: true)]
        public ?int $attendance,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public ?string $notes,
    ) {
    }

    public static function of(int $priority = 0, ?int $attendance = null, ?string $notes = null): self
    {
        if ($priority < 0 || $attendance < 0) {
            throw new NegativeEventFigure();
        }

        return new self($priority, $attendance, OptionalText::of($notes));
    }
}
