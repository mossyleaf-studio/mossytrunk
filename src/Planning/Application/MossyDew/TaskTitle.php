<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Identity\Domain\Language;
use App\Shared\Application\Translator;

final readonly class TaskTitle
{
    private const int MAX_LENGTH = 200;

    public function __construct(private Translator $translator)
    {
    }

    /**
     * @param array{kind: string, id: string, name: string} $owner
     */
    public function __invoke(string $step, array $owner, ?Language $language): string
    {
        $belongsTo = $this->translator->trans('mossydew.owner.'.$owner['kind'], ['name' => $owner['name']], ($language ?? Language::DEFAULT)->value);

        return mb_substr($step.' · '.$belongsTo, 0, self::MAX_LENGTH);
    }
}
