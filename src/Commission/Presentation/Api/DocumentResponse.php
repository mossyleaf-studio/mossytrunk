<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Application\Document\DocumentFormat;
use App\Commission\Application\DownloadDocument\DocumentFile;
use App\Commission\Domain\DocumentKind;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class DocumentResponse
{
    public function __construct(
        private TranslatorInterface $translator,
        private SluggerInterface $slugger,
    ) {
    }

    public function of(DocumentFile $file, DocumentKind $kind, ?int $number = null): Response
    {
        $name = $this->slugger->slug(implode(' ', array_filter([$this->translator->trans('commission.document.'.$kind->value), null === $number ? null : DocumentFormat::number($number), $file->commissionTitle])))->lower()->truncate(100);

        return new Response($file->content, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name.'.pdf'),
        ]);
    }
}
