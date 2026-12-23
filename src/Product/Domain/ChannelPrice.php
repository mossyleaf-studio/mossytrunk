<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'product_channel_price')]
#[ORM\UniqueConstraint(name: 'product_channel_price_unique', columns: ['product_id', 'channel_id', 'format'])]
class ChannelPrice
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'channelPrices')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $channelId;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'price_')]
    private Money $price;

    #[ORM\Column(length: 255, options: ['default' => ''])]
    private string $format;

    public function __construct(Product $product, Ulid $channelId, Money $price, string $format = '')
    {
        $this->id = new Ulid();
        $this->product = $product;
        $this->channelId = $channelId;
        $this->price = $price;
        $this->format = $format;
    }

    public function change(Money $price): void
    {
        $this->price = $price;
    }

    public function isOn(Ulid $channelId): bool
    {
        return $this->channelId->equals($channelId);
    }

    public function channelId(): Ulid
    {
        return $this->channelId;
    }

    public function price(): Money
    {
        return $this->price;
    }

    public function format(): string
    {
        return $this->format;
    }

    public function isFor(string $format): bool
    {
        return VariantLabel::same($this->format, $format);
    }

    public function relabel(string $format): void
    {
        $this->format = $format;
    }
}
