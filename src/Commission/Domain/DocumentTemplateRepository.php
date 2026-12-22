<?php

declare(strict_types=1);

namespace App\Commission\Domain;

interface DocumentTemplateRepository
{
    public function find(DocumentKind $kind): ?DocumentTemplate;

    public function add(DocumentTemplate $template): void;
}
