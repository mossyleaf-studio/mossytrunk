<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Edits;

use MossytrunkInvariants\Overlap\Database;
use MossytrunkInvariants\Overlap\Request;

final class Steps
{
    public const array KINDS = [
        'restock', 'sale', 'count',
        'add format', 'rename format', 'remove format',
        'add variant', 'rename variant', 'remove variant',
        'tick format', 'untick format', 'tick variant', 'untick variant',
        'first variant', 'first format', 'last variant', 'last format',
        'format alone',
        'change category',
        'batch add format', 'batch add variant', 'batch remove format', 'batch remove variant', 'batch swap',
    ];

    private const array FORMATS = ['Prints' => ['15x15', 'A4', '8x8', 'a4'], 'Tailles' => ['38', '40', '42'], 'Stickers' => ['8x8', '38']];
    private const array VARIANTS = ['vert', 'bleu', 'Vert', '8x8', '38'];
    private const array WEIGHTS = ['restock' => 8, 'sale' => 2, 'count' => 2, 'add format' => 3, 'rename format' => 2, 'remove format' => 2, 'add variant' => 2, 'rename variant' => 3, 'remove variant' => 2, 'tick' => 6, 'untick' => 2, 'category' => 3, 'batch add' => 3, 'batch remove' => 3, 'batch swap' => 3, 'format alone' => 2];

    /** @var array<string, true> */
    public array $accepted = [];

    /** @var list<array{string}> */
    private array $played = [];

    /** @var list<string> */
    private array $designVariants = [];

    public function __construct(
        private readonly Request $request,
        private readonly Shop $shop,
        private readonly Database $database,
    ) {
    }

    /**
     * @return list<array<mixed>>
     */
    public static function history(): array
    {
        $steps = 1 === mt_rand(1, 4) ? [
            ['add variant', '8x8'],
            ['add format', 'Prints', '8x8'],
            ['format alone', '8x8'],
            ['restock', 'Lichen print', mt_rand(0, 5), mt_rand(1, 4)],
        ] : [];
        for ($length = mt_rand(3, 14); $length > 0; --$length) {
            $steps[] = self::step();
        }

        return $steps;
    }

    /**
     * @param list<array<mixed>> $steps
     */
    public function problemAfter(array $steps): ?string
    {
        $this->database->reset();
        $this->played = [];
        foreach ($steps as $step) {
            $problem = $this->play($step);
            if (null !== $problem) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * @param list<array<mixed>> $steps
     *
     * @return list<array<mixed>>
     */
    public function narrated(array $steps): array
    {
        $this->problemAfter($steps);

        return $this->played;
    }

    /**
     * @return array<mixed>
     */
    private static function step(): array
    {
        $draw = mt_rand(1, array_sum(self::WEIGHTS));
        foreach (self::WEIGHTS as $word => $weight) {
            if (($draw -= $weight) <= 0) {
                break;
            }
        }
        $pick = static fn (array $from): mixed => $from[mt_rand(0, \count($from) - 1)];
        $product = $pick(['Mousse', 'Mousse', 'Badge', 'Lichen print', 'Lichen taille']);
        $own = $pick(['Mousse', 'Badge']);
        $category = $pick(['Prints', 'Prints', 'Tailles', 'Stickers']);
        $label = $pick([...self::VARIANTS, ...self::FORMATS['Prints'], ...self::FORMATS['Tailles']]);
        $products = array_values(array_filter(['Mousse', 'Badge', 'Lichen print', 'Lichen taille'], static fn (): bool => 1 === mt_rand(0, 1))) ?: [$product];

        return match ($word) {
            'restock', 'sale' => [$word, $product, mt_rand(0, 5), mt_rand(1, 4)],
            'count' => [$word, $product, mt_rand(0, 5), mt_rand(0, 6)],
            'add format' => [$word, $category, $pick(self::FORMATS[$category])],
            'rename format' => [$word, $category, mt_rand(0, 3), $pick(self::FORMATS[$category])],
            'remove format' => [$word, $category, mt_rand(0, 3)],
            'add variant' => [$word, $pick(self::VARIANTS)],
            'rename variant' => [$word, mt_rand(0, 3), $pick(self::VARIANTS)],
            'remove variant' => [$word, mt_rand(0, 3)],
            'tick' => 1 === mt_rand(0, 1) ? [$word, $own, 'format', $pick(self::FORMATS[$category])] : [$word, $own, 'variant', $pick(self::VARIANTS)],
            'untick' => [$word, $own, mt_rand(0, 5)],
            'format alone' => [$word, $pick(self::FORMATS['Prints'])],
            'category' => [$word, $own, $pick(['Prints', 'Tailles', 'Stickers'])],
            'batch add', 'batch remove' => [$word, $label, $products],
            'batch swap' => [$word, $label, 1 === mt_rand(0, 1) ? mb_strtoupper($label) : $pick(self::VARIANTS), $products],
        };
    }

    /**
     * @param array<mixed> $step
     */
    private function play(array $step): ?string
    {
        $this->request->fresh();
        $before = State::read($this->request->connection(), $this->shop);
        $call = $this->call($step, $before);
        if (null === $call) {
            return null;
        }
        [$method, $url, $body] = $call;
        $rows = $this->database->rows();
        sort($rows);
        $refusal = $this->request->send([$method, $url, $body, []]);
        $this->played[] = [implode(' ', array_map(static fn (mixed $part): string => \is_string($part) ? $part : json_encode($part), $step))." : {$method} ".preg_replace('/[0-9A-HJKMNP-TV-Z]{26}/', '{id}', $url).' '.$this->readable($body).(null === $refusal ? '' : " refused {$refusal->getCode()}")];
        if (null !== $refusal) {
            if ($refusal->getCode() < 400 || $refusal->getCode() >= 500) {
                return "the app fails: {$refusal->getMessage()}";
            }
            $left = $this->database->rows();
            sort($left);

            return $rows === $left ? null : "the refused request changed the database:\n".implode("\n", Database::differences($rows, $left));
        }
        $after = State::read($this->request->connection(), $this->shop);

        return Rules::labelsSold($after) ?? $this->judged($step, $before, $after);
    }

    /**
     * @param array<mixed> $step
     */
    private function judged(array $step, State $before, State $after): ?string
    {
        $word = $step[0];
        if (\in_array($word, ['restock', 'sale', 'count'], true)) {
            $this->accepted[$word] = true;
            $item = [$step[1], self::nth($before->products[$step[1]]['labels'], $step[2])];

            return Rules::onlyTheItemMoved($before, $after, $item, 'sale' === $word ? -$step[3] : $step[3], 'count' === $word);
        }
        $lost = $this->tally($word, $before, $after);
        $renaming = match ($word) {
            'rename format' => ['format', array_keys(array_filter($before->products, fn (array $product): bool => $product['category'] === $this->shop->categories[$step[1]])), self::picked($before->categories[$this->shop->categories[$step[1]]], $step[2]), $step[3]],
            'rename variant' => ['variant', ['Lichen print', 'Lichen taille'], self::picked($this->designVariants, $step[1]), $step[2]],
            default => null,
        };
        $mayDrop = \in_array($word, ['untick', 'category', 'batch remove', 'batch swap'], true) || ('tick' === $word && $lost);
        $keeps = \in_array($word, ['add format', 'rename format', 'remove format', 'add variant', 'rename variant'], true);

        return Rules::afterEdit($before, $after, $renaming, $mayDrop, $keeps);
    }

    private function tally(string $word, State $before, State $after): bool
    {
        $lost = false;
        foreach ($before->products as $name => $held) {
            $now = $after->products[$name];
            foreach ([0 => 'format', 1 => 'variant'] as $side => $kind) {
                $former = State::parts($held['labels'], $held['formats'], $side);
                $parts = State::parts($now['labels'], $now['formats'], $side);
                $more = [] !== array_diff($parts, $former);
                $fewer = [] !== array_diff($former, $parts);
                $lost = $lost || $fewer;
                if ([] === $former && [] !== $parts) {
                    $this->accepted["first {$kind}"] = true;
                }
                if ([] !== $former && [] === $parts) {
                    $this->accepted["last {$kind}"] = true;
                }
                if ('tick' === $word || 'untick' === $word) {
                    if ($more) {
                        $this->accepted["tick {$kind}"] = true;
                    }
                    if ($fewer) {
                        $this->accepted["untick {$kind}"] = true;
                    }
                }
                if ('batch add' === $word && $more) {
                    $this->accepted["batch add {$kind}"] = true;
                }
                if ('batch remove' === $word && $fewer) {
                    $this->accepted["batch remove {$kind}"] = true;
                }
            }
            if ('category' === $word && $held['category'] !== $now['category']) {
                $this->accepted['change category'] = true;
            }
        }
        if (\in_array($word, ['add format', 'rename format', 'remove format'], true) && $before->categories !== $after->categories) {
            $this->accepted[$word] = true;
        }

        if (\in_array($word, ['add variant', 'rename variant', 'remove variant', 'batch swap', 'format alone'], true)) {
            $this->accepted[$word] = true;
        }

        return $lost;
    }

    /**
     * @param array<mixed> $step
     *
     * @return array{string, string, array<mixed>}|null
     */
    private function call(array $step, State $state): ?array
    {
        [$word] = $step;
        switch ($word) {
            case 'restock':
            case 'sale':
            case 'count':
                $labels = $state->products[$step[1]]['labels'];
                $nth = self::nth($labels, $step[2]);
                $item = ['productId' => $this->shop->products[$step[1]], 'variant' => null === $nth ? null : $labels[$nth]];

                return match ($word) {
                    'restock' => ['POST', '/api/stock/restock', [...$item, 'quantity' => $step[3], 'totalPaid' => 100 * $step[3]]],
                    'sale' => ['POST', '/api/orders', ['placedAt' => '2026-07-10T15:00', 'lines' => [[...$item, 'quantity' => $step[3]]]]],
                    'count' => ['POST', "/api/events/{$this->shop->countEvent}/stock-checks", ['items' => [[...$item, 'counted' => $step[3]]]]],
                };
            case 'add format':
            case 'remove format':
                $id = $this->shop->categories[$step[1]];
                $formats = $state->categories[$id];
                if ('add format' === $word) {
                    $formats[] = $step[2];
                } elseif ([] === $formats) {
                    return null;
                } else {
                    array_splice($formats, $step[2] % \count($formats), 1);
                }

                return ['PUT', "/api/categories/{$id}", ['name' => $step[1], 'color' => '#336699', 'variants' => $formats]];
            case 'rename format':
                $id = $this->shop->categories[$step[1]];

                return [] === $state->categories[$id] ? null : ['POST', "/api/categories/{$id}/variant-renaming", ['from' => self::picked($state->categories[$id], $step[2]), 'to' => $step[3]]];
            case 'add variant':
                return ['POST', "/api/designs/{$this->shop->design}/variants", ['label' => $step[1]]];
            case 'rename variant':
            case 'remove variant':
                $this->designVariants = json_decode((string) $this->request->connection()->fetchOne('SELECT variants FROM design'), true);
                if ([] === $this->designVariants) {
                    return null;
                }
                $from = self::picked($this->designVariants, $step[1]);

                return 'rename variant' === $word
                    ? ['POST', "/api/designs/{$this->shop->design}/variant-renaming", ['from' => $from, 'to' => $step[2]]]
                    : ['POST', "/api/designs/{$this->shop->design}/variant-removal", ['label' => $from]];
            case 'tick':
            case 'untick':
            case 'category':
                return $this->productForm($step, $state->products[$step[1]], $state);
            case 'format alone':
                return $this->formatAlone($step[1], $state);
            case 'batch swap':
                return ['POST', '/api/products/batch', ['productIds' => $this->ids($step[3]), 'removeVariants' => [$step[1]], 'addVariants' => [$step[2]]]];
            default:
                $change = ['batch add' => 'addVariants', 'batch remove' => 'removeVariants'][$word];

                return ['POST', '/api/products/batch', ['productIds' => $this->ids($step[2]), $change => [$step[1]]]];
        }
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function ids(array $names): array
    {
        return array_map(fn (string $name): string => $this->shop->products[$name], $names);
    }

    /**
     * @param array<mixed>                                                                                      $step
     * @param array{category: string, formats: list<string>, labels: list<string>, headline: int, name: string} $product
     *
     * @return array{string, string, array<mixed>}|null
     */
    private function productForm(array $step, array $product, State $state): ?array
    {
        [$word, $name] = $step;
        $category = $product['category'];
        $labels = $product['labels'];
        $known = $product['formats'];
        [$formats, $variants] = [self::spelled($labels, $known, 0), self::spelled($labels, $known, 1)];
        $offered = self::combined($formats, $variants);
        $unticked = array_udiff($offered, $labels, strcasecmp(...));

        if ('untick' === $word) {
            if ([] === $labels) {
                return null;
            }
            array_splice($labels, $step[2] % \count($labels), 1);
        } else {
            if ('category' === $word) {
                $category = $this->shop->categories[$step[2]];
                if ($category === $product['category']) {
                    return null;
                }
                $known = $state->categories[$category];
                $formats = array_values(array_uintersect($formats, $known, strcasecmp(...))) ?: \array_slice($known, 0, 1);
            } elseif ('format' === $step[2]) {
                $format = array_find($known, static fn (string $format): bool => 0 === strcasecmp($format, $step[3]));
                if (null === $format) {
                    return null;
                }
                $formats = \in_array($format, $formats, true) ? array_values(array_diff($formats, [$format])) : [...$formats, $format];
            } else {
                $held = array_find($variants, static fn (string $variant): bool => 0 === strcasecmp($variant, $step[3]));
                $variants = array_values(array_diff($variants, [$held]));
                if ($held !== $step[3]) {
                    $variants[] = $step[3];
                }
            }
            $labels = array_values(array_udiff(self::combined($formats, $variants), $unticked, strcasecmp(...)));
        }

        return ['PUT', "/api/products/{$this->shop->products[$name]}", ['name' => $product['name'], 'categoryId' => $category, 'variants' => $labels, 'sellingPrice' => $product['headline']]];
    }

    /**
     * @return array{string, string, array<mixed>}|null
     */
    private function formatAlone(string $format, State $state): ?array
    {
        $product = $state->products['Lichen print'];
        $known = array_find($product['formats'], static fn (string $held): bool => 0 === strcasecmp($held, $format));
        if (null === $known || array_any($product['labels'], static fn (string $label): bool => 0 === strcasecmp($label, $known))) {
            return null;
        }

        return ['PUT', "/api/products/{$this->shop->products['Lichen print']}", ['name' => $product['name'], 'categoryId' => $product['category'], 'variants' => [...$product['labels'], $known], 'sellingPrice' => $product['headline']]];
    }

    /**
     * @param list<string> $formats
     * @param list<string> $variants
     *
     * @return list<string>
     */
    private static function combined(array $formats, array $variants): array
    {
        if ([] === $formats || [] === $variants) {
            return [...$formats, ...$variants];
        }

        return array_merge(...array_map(static fn (string $format): array => array_map(static fn (string $variant): string => "{$format} · {$variant}", $variants), $formats));
    }

    /**
     * @param list<string> $labels
     * @param list<string> $known
     * @param 0|1          $side
     *
     * @return list<string>
     */
    private static function spelled(array $labels, array $known, int $side): array
    {
        $parts = [];
        foreach ($labels as $label) {
            $key = State::split($label, $known)[$side];
            if (null !== $key) {
                $split = explode(' · ', $label, 2);
                $parts[$key] ??= $split[$side] ?? $label;
            }
        }

        return array_values($parts);
    }

    /**
     * @param list<string> $from
     */
    private static function picked(array $from, int $draw): string
    {
        return $from[$draw % \count($from)];
    }

    /**
     * @param list<string> $labels
     */
    private static function nth(array $labels, int $draw): ?int
    {
        return [] === $labels ? null : $draw % \count($labels);
    }

    /**
     * @param array<mixed> $body
     */
    private function readable(array $body): string
    {
        $names = array_flip([...$this->shop->products, ...$this->shop->categories]);

        return strtr((string) json_encode($body, \JSON_UNESCAPED_UNICODE), $names);
    }
}
