<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector;

use App\Integration\Application\Exception\InvalidServicePayload;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\UnreadableSale;
use App\Shared\Domain\Exception\InvalidDecimalAmount;
use App\Shared\Infrastructure\Http\Json;

final class ReadableSale
{
    /**
     * @param array<string, mixed>                         $payload
     * @param \Closure(array<string, mixed>): ExternalSale $map
     */
    public static function of(\Closure $map, array $payload, string $referenceField): ExternalSale|UnreadableSale
    {
        try {
            return $map($payload);
        } catch (InvalidServicePayload|InvalidDecimalAmount) {
            return new UnreadableSale(trim(Json::string($payload[$referenceField] ?? '')));
        }
    }
}
