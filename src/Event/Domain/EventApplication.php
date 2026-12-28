<?php

declare(strict_types=1);

namespace App\Event\Domain;

use App\Event\Domain\Exception\ApplicationClosesAfterEvent;
use App\Event\Domain\Exception\ApplicationClosesBeforeOpening;
use App\Event\Domain\Exception\ApplicationOpensAfterEvent;
use App\Event\Domain\Exception\InvalidApplicationLink;
use App\Event\Domain\Exception\MissingClosingDay;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\OptionalText;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class EventApplication
{
    private function __construct(
        #[ORM\Column(type: 'date_immutable', nullable: true)]
        private ?\DateTimeImmutable $opensOn,
        #[ORM\Column(length: 20, enumType: ApplicationClosing::class)]
        private ApplicationClosing $closing,
        #[ORM\Column(type: 'date_immutable', nullable: true)]
        private ?\DateTimeImmutable $closesOn,
        #[ORM\Column(length: 2048, nullable: true)]
        private ?string $link,
    ) {
    }

    public static function of(?\DateTimeImmutable $opensOn = null, ApplicationClosing $closing = ApplicationClosing::NotAnnounced, ?\DateTimeImmutable $closesOn = null, ?string $link = null): self
    {
        $opensOn = null === $opensOn ? null : BusinessTime::midnightOfDate($opensOn);
        $closesOn = ApplicationClosing::Day === $closing ? self::closingDay($closesOn) : null;

        if (null !== $opensOn && null !== $closesOn && $closesOn < $opensOn) {
            throw new ApplicationClosesBeforeOpening();
        }

        return new self($opensOn, $closing, $closesOn, self::webAddress($link));
    }

    private static function closingDay(?\DateTimeImmutable $day): \DateTimeImmutable
    {
        return BusinessTime::midnightOfDate($day ?? throw new MissingClosingDay());
    }

    private static function webAddress(?string $link): ?string
    {
        $link = OptionalText::of($link);

        if (null !== $link && 1 !== preg_match('~^https?://[^\s/?#]+[^\s]*$~i', $link)) {
            throw new InvalidApplicationLink();
        }

        return $link;
    }

    public function within(\DateTimeImmutable $lastDay): self
    {
        $last = $lastDay->format('Y-m-d');

        if (null !== $this->opensOn && $this->opensOn->format('Y-m-d') > $last) {
            throw new ApplicationOpensAfterEvent();
        }
        if (null !== $this->closesOn && $this->closesOn->format('Y-m-d') > $last) {
            throw new ApplicationClosesAfterEvent();
        }

        return $this;
    }

    public function opensOn(): ?\DateTimeImmutable
    {
        return $this->opensOn;
    }

    public function closing(): ApplicationClosing
    {
        return $this->closing;
    }

    public function closesOn(): ?\DateTimeImmutable
    {
        return $this->closesOn;
    }

    public function link(): ?string
    {
        return $this->link;
    }
}
