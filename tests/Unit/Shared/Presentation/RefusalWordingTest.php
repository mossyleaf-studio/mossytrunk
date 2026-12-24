<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Presentation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

final class RefusalWordingTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function missingElements(): iterable
    {
        yield 'order line, fr' => ['order_line', 'fr', 'Ligne de commande introuvable (x).'];
        yield 'order line, en' => ['order_line', 'en', 'Order line not found (x).'];
        yield 'order supply, fr' => ['order_supply', 'fr', 'Fourniture de la commande introuvable (x).'];
        yield 'order supply, en' => ['order_supply', 'en', 'Order supply not found (x).'];
        yield 'channel cost, fr' => ['channel_cost', 'fr', 'Frais de canal introuvable (x).'];
        yield 'channel cost, en' => ['channel_cost', 'en', 'Channel cost not found (x).'];
        yield 'MossyDew link, fr' => ['mossydew_link', 'fr', 'Liaison MossyDew introuvable (x).'];
        yield 'MossyDew link, en' => ['mossydew_link', 'en', 'MossyDew link not found (x).'];
    }

    #[DataProvider('missingElements')]
    public function testAMissingElementIsNamed(string $subject, string $locale, string $message): void
    {
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', \dirname(__DIR__, 4).'/translations/exceptions+intl-icu.'.$locale.'.yaml', $locale, 'exceptions+intl-icu');

        self::assertSame($message, $translator->trans('shared.not_found', ['subject' => $subject, 'id' => 'x'], 'exceptions'));
    }
}
