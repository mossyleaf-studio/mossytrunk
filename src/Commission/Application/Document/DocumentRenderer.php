<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

final readonly class DocumentRenderer
{
    public function __construct(
        private DocumentValues $values,
        private WordTemplates $templates,
        private PdfConverter $converter,
    ) {
    }

    public function word(string $template, DocumentData $data): string
    {
        return $this->templates->fill($template, $this->values->of($data), $this->values->lines($data));
    }

    public function pdf(string $template, DocumentData $data): string
    {
        return $this->converter->convert($this->word($template, $data));
    }
}
