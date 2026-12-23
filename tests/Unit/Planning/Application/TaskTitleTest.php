<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Planning\Application\MossyDew\TaskTitle;
use App\Shared\Application\Translator;
use PHPUnit\Framework\TestCase;

final class TaskTitleTest extends TestCase
{
    public function testTheTitleIsTheStepAndWhatItBelongsToInTheLinkedUsersLanguage(): void
    {
        $translator = self::createStub(Translator::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key, array $parameters, ?string $locale): string => \sprintf('%s %s %s', $locale, $key, json_encode($parameters, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)));

        self::assertSame('Croquis · fr mossydew.owner.collection {"name":"Forêt"}', (new TaskTitle($translator))('Croquis', ['kind' => 'collection', 'id' => '1', 'name' => 'Forêt'], 'fr'));
    }

    public function testATitleTooLongForMossyDewIsCut(): void
    {
        $title = (new TaskTitle(self::createStub(Translator::class)))(str_repeat('é', 300), ['kind' => 'design', 'id' => '1', 'name' => 'Renard'], 'fr');

        self::assertSame(str_repeat('é', 200), $title);
    }
}
