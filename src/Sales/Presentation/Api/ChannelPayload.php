<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Api;

use App\Sales\Domain\ChannelKind;
use App\Shared\Presentation\RouteRequirement;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChannelPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'channel.name.required')]
        #[Assert\Length(max: 100)]
        public string $name = '',
        #[Assert\Regex('/^'.RouteRequirement::SERVICE.'$/', message: 'channel.service.invalid')]
        public ?string $service = null,
        #[Assert\Choice(callback: [self::class, 'kinds'], message: 'channel.kind.invalid')]
        public string $kind = 'online',
    ) {
    }

    /**
     * @return list<string>
     */
    public static function kinds(): array
    {
        return array_column(ChannelKind::cases(), 'value');
    }

    public function kind(): ChannelKind
    {
        return ChannelKind::from($this->kind);
    }
}
