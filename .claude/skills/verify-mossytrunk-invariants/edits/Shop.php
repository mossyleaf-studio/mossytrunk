<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Edits;

use App\Identity\Domain\Email;
use App\Identity\Domain\User;
use App\Identity\Domain\Workspace;
use App\Identity\Infrastructure\Security\SecurityUser;
use App\Sales\Domain\SalesChannel;
use Doctrine\ORM\EntityManagerInterface;
use MossytrunkInvariants\Overlap\Request;
use Symfony\Component\Uid\Ulid;

final class Shop
{
    /** @var array<string, string> */
    public array $categories = [];

    /** @var array<string, string> */
    public array $products = [];

    public string $design;
    public string $saleEvent;
    public string $countEvent;

    public static function open(Request $request): self
    {
        $em = $request->services()->get(EntityManagerInterface::class);
        $since = new \DateTimeImmutable('2026-06-01 10:00');
        $workspace = Workspace::create('Atelier', $since);
        $user = User::join('account', Email::of('louis@mossytrunk.test'), $workspace, $since);
        $em->persist($workspace);
        $em->persist($user);
        $em->persist(SalesChannel::main($workspace, 'Marchés', $since));
        $em->flush();
        $request->user = SecurityUser::fromUser($user);

        $shop = new self();
        foreach (['Prints' => ['15x15', 'A4'], 'Tailles' => ['38', '40'], 'Stickers' => []] as $name => $formats) {
            $shop->categories[$name] = self::post($request, '/api/categories', ['name' => $name, 'color' => '#336699', 'variants' => $formats])['id'];
        }
        $online = self::post($request, '/api/sales-channels', ['name' => 'Boutique', 'kind' => 'online'])['id'];
        $shop->products['Mousse'] = self::post($request, '/api/products', ['name' => 'Mousse', 'categoryId' => $shop->categories['Prints'], 'variants' => ['15x15', 'A4'], 'formatPrices' => ['15x15' => 500, 'A4' => 900]])['id'];
        $shop->products['Badge'] = self::post($request, '/api/products', ['name' => 'Badge', 'categoryId' => $shop->categories['Stickers'], 'sellingPrice' => 300])['id'];
        $shop->design = self::post($request, '/api/designs', ['name' => 'Lichen', 'categoryIds' => [$shop->categories['Prints'], $shop->categories['Tailles']], 'variants' => ['vert']])['id'];
        self::post($request, "/api/designs/{$shop->design}/validation", []);
        foreach (['Lichen print' => 'Prints', 'Lichen taille' => 'Tailles'] as $name => $category) {
            $shop->products[$name] = (string) Ulid::fromString((string) $request->connection()->fetchOne("SELECT id FROM product WHERE category_id = ? AND name LIKE '%Lichen'", [self::uuid($shop->categories[$category])]));
        }
        $shop->priced($request, $online);
        $shop->saleEvent = self::post($request, '/api/events', ['name' => 'Vente', 'location' => 'Lyon', 'startDate' => '2026-07-09', 'endDate' => '2026-07-12'])['id'];
        $shop->countEvent = self::post($request, '/api/events', ['name' => 'Inventaire', 'location' => 'Lille', 'startDate' => '2026-08-01', 'endDate' => '2026-08-02'])['id'];

        return $shop;
    }

    public static function uuid(string $id): string
    {
        return Ulid::fromString($id)->toRfc4122();
    }

    private function priced(Request $request, string $online): void
    {
        $formats = ['Mousse' => ['15x15', 'A4'], 'Badge' => [null], 'Lichen print' => ['15x15', 'A4'], 'Lichen taille' => ['38', '40']];
        $cents = 1_000;
        foreach ($this->products as $name => $id) {
            $channelPrices = [];
            foreach ($formats[$name] as $format) {
                self::post($request, "/api/products/{$id}/prices", ['price' => $cents += 70, 'since' => '2026-01-01', 'format' => $format]);
                $channelPrices[] = ['channelId' => $online, 'format' => $format, 'price' => $cents += 70];
            }
            $held = $request->connection()->fetchAssociative('SELECT name, category_id, variants, selling_price_cents FROM product WHERE id = ?', [self::uuid($id)]);
            \assert(false !== $held);
            self::call($request, 'PUT', "/api/products/{$id}", [
                'name' => $held['name'],
                'categoryId' => (string) Ulid::fromString($held['category_id']),
                'variants' => json_decode($held['variants'], true),
                'sellingPrice' => $held['selling_price_cents'],
                'channelPrices' => $channelPrices,
            ]);
        }
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private static function post(Request $request, string $url, array $body): array
    {
        return self::call($request, 'POST', $url, $body);
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private static function call(Request $request, string $method, string $url, array $body): array
    {
        $request->fresh();
        $refusal = $request->send([$method, $url, $body, []]);
        if (null !== $refusal) {
            throw new \RuntimeException("The check itself is broken: « {$method} {$url} » answers {$refusal->getMessage()}");
        }

        return json_decode($request->answer ?: '[]', true) ?? [];
    }
}
