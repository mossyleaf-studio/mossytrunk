<?php

declare(strict_types=1);

namespace App\Commission\Application\Exception;

use App\Commission\Domain\Exception\InvalidCommission;

final class TemplateWithDoctype extends InvalidCommission
{
    public function __construct()
    {
        parent::__construct('commission.template_doctype');
    }
}
