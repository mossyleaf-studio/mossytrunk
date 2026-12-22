<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

interface WordTemplates
{
    /**
     * @return list<string>
     */
    public function variables(string $template): array;

    /**
     * @param array<string, string>       $values
     * @param list<array<string, string>> $lines
     */
    public function fill(string $template, array $values, array $lines): string;
}
