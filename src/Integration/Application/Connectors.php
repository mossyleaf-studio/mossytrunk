<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Application\Exception\ServiceLacksCapability;
use App\Integration\Application\Exception\ServiceNotRegistered;
use App\Order\Domain\Order;
use App\Shared\Application\Translator;

final readonly class Connectors
{
    /** @var array<string, SalesConnector> */
    private array $connectors;

    /**
     * @param iterable<SalesConnector> $connectors
     */
    public function __construct(iterable $connectors, private Translator $translator)
    {
        $byKey = [];
        foreach ($connectors as $connector) {
            $byKey[$connector->describe()->key] = $connector;
        }
        ksort($byKey);
        $this->connectors = $byKey;
    }

    public function get(string $service): SalesConnector
    {
        return $this->connectors[$service] ?? throw new ServiceNotRegistered($service);
    }

    /**
     * @template T of SalesConnector
     *
     * @param class-string<T> $port
     *
     * @return T
     */
    public function capable(string $service, string $port): SalesConnector
    {
        $connector = $this->get($service);
        if (!$connector instanceof $port) {
            throw new ServiceLacksCapability($connector->describe()->label, self::capabilityName($port));
        }

        return $connector;
    }

    /**
     * @param class-string $port
     */
    private static function capabilityName(string $port): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', (new \ReflectionClass($port))->getShortName()));
    }

    /**
     * @return list<DescriptionReading>
     */
    public function describing(): array
    {
        $describing = [];
        foreach ($this->connectors as $connector) {
            if ($connector instanceof DescriptionReading) {
                $describing[] = $connector;
            }
        }

        return $describing;
    }

    public function has(string $service): bool
    {
        return isset($this->connectors[$service]);
    }

    /**
     * @return list<SalesConnector>
     */
    public function all(): array
    {
        return array_values($this->connectors);
    }

    public function labelOf(string $source): string
    {
        if (Order::MANUAL === $source) {
            return $this->translator->trans('order.source.manual');
        }

        return isset($this->connectors[$source]) ? $this->connectors[$source]->describe()->label : $source;
    }
}
