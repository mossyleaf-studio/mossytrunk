<?php

declare(strict_types=1);

namespace App\Integration\Domain\Exception;

final class ExternalTextTooLong extends InvalidExternalItem
{
    public function __construct(int $max)
    {
        parent::__construct('integration.external_text_too_long', ['max' => $max]);
    }
}
