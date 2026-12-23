<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Shared\Domain\VariantLabel;
use Doctrine\ORM\Mapping as ORM;

trait AnswersToVariantLabels
{
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $formerVariant = null;

    public function variantNamed(string $variant): ?string
    {
        return $this->variants->named($variant);
    }

    public function wasSoldAs(string $suffix): bool
    {
        return VariantLabel::same($this->formerVariant, $suffix);
    }
}
