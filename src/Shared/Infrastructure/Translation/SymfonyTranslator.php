<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Translation;

use App\Shared\Application\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SymfonyTranslator implements Translator
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function trans(string $key, array $parameters = [], ?string $locale = null): string
    {
        return $this->translator->trans($key, $parameters, 'messages', $locale);
    }
}
