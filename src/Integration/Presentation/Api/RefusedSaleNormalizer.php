<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Integration\Application\ImportSales\RefusedSale;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class RefusedSaleNormalizer implements NormalizerInterface
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array{reference: string, placedAt: string, reason: string}
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof RefusedSale);

        return [
            'reference' => $data->reference,
            'placedAt' => $data->placedAt->format(\DateTimeInterface::ATOM),
            'reason' => $this->translator->trans($data->refusal->getMessage(), $data->refusal->parameters(), 'exceptions'),
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof RefusedSale;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [RefusedSale::class => true];
    }
}
