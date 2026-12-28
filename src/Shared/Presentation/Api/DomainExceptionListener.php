<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Api;

use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\FieldRefusal;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class DomainExceptionListener
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if (!$exception instanceof DomainException) {
            return;
        }

        $status = $exception instanceof NotFound ? Response::HTTP_NOT_FOUND : Response::HTTP_UNPROCESSABLE_ENTITY;

        $event->setResponse(new ProblemResponse(
            $this->translator->trans('problem.business_rule'),
            $status,
            $this->translator->trans($exception->getMessage(), $exception->parameters(), 'exceptions'),
            $exception instanceof FieldRefusal ? $exception->field() : null,
        ));
    }
}
