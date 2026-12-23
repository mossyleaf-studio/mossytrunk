<?php

declare(strict_types=1);

namespace App\Reference\Application;

use App\Reference\Domain\ReferenceSubject;
use App\Reference\Domain\ReferenceTemplate;
use Psr\Clock\ClockInterface;

final readonly class ReferenceExample
{
    private const string CATEGORY_CODE = 'PRI';
    private const string NAME_CODE = 'FOR';

    public function __construct(private ClockInterface $clock)
    {
    }

    public function of(ReferenceTemplate $template, int $number): string
    {
        return $template->render(ReferenceSubject::named($this->clock->now(), self::CATEGORY_CODE, self::NAME_CODE), $number);
    }
}
