<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ExportOrdersQuery
{
    public function __construct(
        #[Assert\NotBlank(message: 'date.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $from = '',
        #[Assert\NotBlank(message: 'date.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $to = '',
    ) {
    }
}
