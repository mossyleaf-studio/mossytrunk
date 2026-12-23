<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Identity\Domain\Language;
use App\Planning\Application\MossyDew\TaskTitle;
use App\Shared\Application\Translator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaskTitleTest extends TestCase
{
    #[DataProvider('languages')]
    public function testTheTitleIsTheStepAndWhatItBelongsToInTheLinkedUsersLanguage(?Language $language, string $locale): void
    {
        $translator = self::createStub(Translator::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key, array $parameters, ?string $locale): string => \sprintf('%s %s %s', $locale, $key, json_encode($parameters, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)));

        self::assertSame("Croquis · $locale mossydew.owner.collection {\"name\":\"Forêt\"}", (new TaskTitle($translator))('Croquis', ['kind' => 'collection', 'id' => '1', 'name' => 'Forêt'], $language));
    }

    /**
     * @return iterable<string, array{?Language, string}>
     */
    public static function languages(): iterable
    {
        yield 'none chosen' => [null, 'en'];
        yield 'French' => [Language::French, 'fr'];
    }

    public function testATitleTooLongForMossyDewIsCut(): void
    {
        $title = (new TaskTitle(self::createStub(Translator::class)))(str_repeat('é', 300), ['kind' => 'design', 'id' => '1', 'name' => 'Renard'], null);

        self::assertSame(str_repeat('é', 200), $title);
    }
}
