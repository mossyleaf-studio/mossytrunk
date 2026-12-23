<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class MossyDewTokenPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'mossydew.token.required', normalizer: 'trim')]
        #[Assert\Length(max: 200, maxMessage: 'field.invalid')]
        public string $token = '',
    ) {
    }
}
