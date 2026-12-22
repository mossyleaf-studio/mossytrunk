<?php

declare(strict_types=1);

namespace App\Commission\Application\UploadTemplate;

use App\Commission\Application\Document\DocumentRenderer;
use App\Commission\Application\Document\Placeholders;
use App\Commission\Application\Document\SampleDocument;
use App\Commission\Application\Document\TemplateInspector;
use App\Commission\Application\Document\WordTemplates;
use App\Commission\Application\Exception\MisplacedPlaceholder;
use App\Commission\Application\Exception\MissingPlaceholder;
use App\Commission\Application\Exception\UnknownPlaceholder;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentTemplate;
use App\Commission\Domain\DocumentTemplateRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;

final readonly class UploadTemplateHandler
{
    public function __construct(
        private DocumentTemplateRepository $templates,
        private TemplateInspector $inspector,
        private WordTemplates $word,
        private DocumentRenderer $renderer,
        private SampleDocument $sample,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(DocumentKind $kind, string $content): void
    {
        $this->assertUsable($kind, $content);
        $template = $this->templates->find($kind);
        if (null === $template) {
            $this->templates->add(new DocumentTemplate($this->workspace->current(), $kind, $content));
        } else {
            $template->replace($content);
        }
        $this->transaction->saveChanges();
    }

    private function assertUsable(DocumentKind $kind, string $content): void
    {
        $this->inspector->assertSafe($content);
        $variables = $this->word->variables($content);
        foreach (array_diff($variables, Placeholders::VALUES, Placeholders::LINES) as $unknown) {
            throw new UnknownPlaceholder($unknown);
        }
        foreach (Placeholders::missingFrom($kind, $variables) as $missing) {
            throw new MissingPlaceholder($missing);
        }
        $filled = $this->renderer->word($content, $this->sample->of($kind));
        foreach ($this->word->variables($filled) as $left) {
            throw new MisplacedPlaceholder(explode('#', $left)[0]);
        }
    }
}
