<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\Website;

use App\Integration\Application\CatalogueChanges;
use App\Integration\Application\Exception\InvalidServicePayload;
use App\Integration\Application\ExternalLine;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Integration\Application\UnreadableSale;
use App\Integration\Application\UpcomingEvent;
use App\Integration\Infrastructure\Connector\ReadableSale;
use App\Integration\Infrastructure\Connector\RequiredField;
use App\Order\Domain\PaymentMethod;
use App\Shared\Domain\Money;
use App\Shared\Infrastructure\Http\Json;

final class WebsitePayloadMapper
{
    private const string SERVICE = 'Website';
    private const int MAX_REASON = 300;
    private const string NO_REASON = 'HTTP 422';

    /**
     * @return list<ExternalSale|UnreadableSale>
     */
    public function sales(mixed $orders): array
    {
        $list = self::objects($orders) ?? throw new \UnexpectedValueException('The website answered something else than a list of objects.');

        return array_map(fn (array $order): ExternalSale|UnreadableSale => ReadableSale::of($this->sale(...), $order, 'id'), $list);
    }

    /**
     * @param array<string, mixed> $order
     */
    public function sale(array $order): ExternalSale
    {
        $id = RequiredField::string(self::SERVICE, $order, 'id');
        $reference = trim(Json::string($order['reference'] ?? ''));
        $cancelledAt = '' === trim(Json::string($order['cancelledAt'] ?? '')) ? null : RequiredField::instant(self::SERVICE, $order, 'cancelledAt');

        return new ExternalSale(
            $id,
            '' === $reference ? $id : $reference,
            RequiredField::instant(self::SERVICE, $order, 'placedAt'),
            array_map(self::line(...), self::objects($order['lines'] ?? null) ?? throw new InvalidServicePayload(self::SERVICE, 'lines')),
            Money::cents(RequiredField::whole(self::SERVICE, $order, 'goods', 0)),
            Money::cents(RequiredField::whole(self::SERVICE, $order, 'shipping', 0)),
            PaymentMethod::Card,
            Money::zero(),
            $cancelledAt,
        );
    }

    /**
     * @param list<StockedProduct> $products
     * @param list<UpcomingEvent>  $events
     * @param list<string>         $leftOut
     *
     * @return array{products: list<array{id: string, reference: string, name: string, category: array{id: string, name: string}, displayName: string, price: int, variants: list<array{name: ?string, sku: string, stock: int, price: int, format: ?string, option: ?string}>, collection: array{id: string, name: string}|null}>, events: list<array{id: string, name: string, place: string, startsOn: string, endsOn: string}>, leftOut: list<string>}
     */
    public function catalogue(array $products, array $events, array $leftOut): array
    {
        return ['products' => array_map(static fn (StockedProduct $product): array => [
            'id' => $product->id,
            'reference' => $product->reference,
            'name' => $product->name,
            'category' => ['id' => $product->category->id, 'name' => $product->category->name],
            'displayName' => $product->displayName,
            'price' => $product->price->amount(),
            'variants' => array_map(static fn (StockedItem $item): array => ['name' => $item->variant, 'sku' => $item->sku, 'stock' => $item->available, 'price' => $item->price->amount(), 'format' => $item->format, 'option' => $item->option], $product->items),
            'collection' => null === $product->collection ? null : ['id' => $product->collection->id, 'name' => $product->collection->name],
        ], $products), 'events' => array_map(static fn (UpcomingEvent $event): array => [
            'id' => $event->id,
            'name' => $event->name,
            'place' => $event->place,
            'startsOn' => $event->startsOn,
            'endsOn' => $event->endsOn,
        ], $events), 'leftOut' => $leftOut];
    }

    /**
     * @param array<mixed> $answer
     */
    public function changes(array $answer): CatalogueChanges
    {
        return new CatalogueChanges(self::whole($answer['created'] ?? null, 0), self::whole($answer['updated'] ?? null, 0), self::whole($answer['retired'] ?? null, 0));
    }

    public function refusalReason(string $answer): string
    {
        $problem = json_decode($answer, true);
        $detail = \is_array($problem) && \is_string($problem['detail'] ?? null) ? $problem['detail'] : '';
        $reason = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $detail));

        return '' === $reason ? self::NO_REASON : mb_substr($reason, 0, self::MAX_REASON);
    }

    /**
     * @param array<string, mixed> $line
     */
    private static function line(array $line): ExternalLine
    {
        $sku = trim(Json::string($line['sku'] ?? ''));
        $name = trim(Json::string($line['name'] ?? ''));
        $variant = trim(Json::string($line['variant'] ?? ''));
        $productId = trim(Json::string($line['productId'] ?? ''));

        return new ExternalLine(
            $sku,
            '' === $name ? $sku : $name,
            Money::cents(RequiredField::whole(self::SERVICE, $line, 'unitPrice', 0)),
            RequiredField::whole(self::SERVICE, $line, 'quantity', 1),
            '' === $variant ? null : $variant,
            sku: '' === $sku ? null : $sku,
            productId: '' === $productId ? null : $productId,
        );
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private static function objects(mixed $value): ?array
    {
        if (!\is_array($value) || !array_is_list($value) || !array_all($value, static fn (mixed $item): bool => \is_array($item))) {
            return null;
        }

        return array_map(Json::object(...), $value);
    }

    private static function whole(mixed $value, int $least): int
    {
        return \is_int($value) && $value >= $least ? $value : throw new \UnexpectedValueException('The website answered an unreadable amount or quantity.');
    }
}
