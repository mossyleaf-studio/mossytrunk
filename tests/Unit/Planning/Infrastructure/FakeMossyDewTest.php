<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Infrastructure;

use App\Planning\Application\MossyDew\Exception\MossyDewFailure;
use App\Planning\Application\MossyDew\RemoteTask;
use App\Planning\Domain\TaskContent;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use PHPUnit\Framework\TestCase;

final class FakeMossyDewTest extends TestCase
{
    public function testItBehavesLikeMossyDew(): void
    {
        $fake = new FakeMossyDew();
        $content = new TaskContent('Croquis', null, null, FakeMossyDew::PROJECT, false);

        self::assertSame(['Atelier', 'Perso'], array_column($fake->projects('mdp_x'), 'name'));
        $first = $fake->create('mdp_x', 'one', $content);
        self::assertSame(['T1', null, 'one', '1'], [$first->id, $first->notes, $first->externalId, $fake->changes('mdp_x', null)->cursor]);
        self::assertSame([], $fake->changes('mdp_x', '1')->changed);
        $fake->update('mdp_x', new RemoteTask('T1', 'Mat', $content));
        self::assertSame(['Mat', 'one'], [$fake->create('mdp_x', 'one', $content)->notes, $fake->find('mdp_x', 'T1')?->externalId]);
        self::assertSame('T2', $fake->create('mdp_x', 'two', $content)->id);
        self::assertSame(['T1', 'T2'], array_keys($fake->changes('mdp_x', '1')->changed));
        $fake->setDone('mdp_x', 'T1', true);
        self::assertTrue($fake->find('mdp_x', 'T1')?->content->done);
        $fake->delete('mdp_x', 'T1');
        self::assertNull($fake->find('mdp_x', 'T1'));
        self::assertSame(['T1'], $fake->changes('mdp_x', '4')->deleted);
        self::assertSame([], $fake->changes('mdp_x', '5')->deleted);
    }

    public function testItCanFailAndStartsOverOnReset(): void
    {
        $fake = new FakeMossyDew();
        $fake->create('mdp_x', 'one', new TaskContent('Croquis', null, null, null, false));
        self::assertTrue($this->fails(static fn () => $fake->projects(FakeMossyDew::REFUSED_TOKEN)));
        $fake->loseChanges();
        self::assertTrue($this->fails(static fn () => $fake->changes('mdp_x', null)));
        $fake->goDown();
        self::assertTrue($this->fails(static fn () => $fake->projects('mdp_x')));
        self::assertTrue($this->fails(static fn () => $fake->create('mdp_x', 'one', new TaskContent('Croquis', null, null, null, false))));
        self::assertTrue($this->fails(static fn () => $fake->find('mdp_x', 'T1')));
        self::assertTrue($this->fails(static fn () => $fake->update('mdp_x', new RemoteTask('T1', null, new TaskContent('Croquis', null, null, null, false)))));
        self::assertTrue($this->fails(static fn () => $fake->setDone('mdp_x', 'T1', true)));
        self::assertTrue($this->fails(static fn () => $fake->delete('mdp_x', 'T1')));

        $fake->reset();

        self::assertSame([], $fake->tasksOf('mdp_x'));
        self::assertSame('0', $fake->changes('mdp_x', null)->cursor);
        self::assertSame('T1', $fake->create('mdp_x', 'one', new TaskContent('Croquis', null, null, null, false))->id);
        self::assertSame('1', $fake->changes('mdp_x', null)->cursor);
    }

    public function testItRefusesACompletionAndRunsAnInterruptionOnce(): void
    {
        $fake = new FakeMossyDew();
        $content = new TaskContent('Croquis', null, null, null, false);
        $interrupted = [];
        $fake->beforeNextCreation(static function (string $externalId) use (&$interrupted): void {
            $interrupted[] = $externalId;
        });
        $fake->create('mdp_x', 'one', $content);
        $fake->create('mdp_x', 'two', $content);
        $fake->refuseToComplete('T1');

        self::assertSame(['one'], $interrupted);
        self::assertTrue($this->fails(static fn () => $fake->setDone('mdp_x', 'T1', true)));
        $fake->setDone('mdp_x', 'T1', false);
        $fake->refuseToComplete('T1', false);
        $fake->setDone('mdp_x', 'T1', true);
        $fake->refuseToComplete('T2');
        $fake->refuseToDelete('T2');
        self::assertTrue($this->fails(static fn () => $fake->delete('mdp_x', 'T2')));
        $fake->beforeNextCreation(static fn () => throw new \LogicException());
        $fake->reset();
        $fake->create('mdp_x', 'one', $content);
        $fake->create('mdp_x', 'two', $content);
        $fake->setDone('mdp_x', 'T2', true);
        self::assertTrue($fake->find('mdp_x', 'T2')?->content->done);
        $fake->delete('mdp_x', 'T2');
        self::assertNull($fake->find('mdp_x', 'T2'));
    }

    private function fails(callable $call): bool
    {
        try {
            $call();
        } catch (MossyDewFailure) {
            return true;
        }

        return false;
    }
}
