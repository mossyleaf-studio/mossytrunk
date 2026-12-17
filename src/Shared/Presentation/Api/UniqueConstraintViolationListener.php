<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Api;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class UniqueConstraintViolationListener
{
    private const string GENERIC = 'conflict.generic';

    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $violation = $this->violationIn($event->getThrowable());

        if (null === $violation) {
            return;
        }

        $event->setResponse(new ProblemResponse(
            $this->translator->trans('problem.conflict'),
            Response::HTTP_CONFLICT,
            $this->detailOf($violation),
        ));
    }

    private function violationIn(\Throwable $throwable): ?UniqueConstraintViolationException
    {
        for ($cause = $throwable; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof UniqueConstraintViolationException) {
                return $cause;
            }
        }

        return null;
    }

    private function detailOf(UniqueConstraintViolationException $violation): string
    {
        if (1 === preg_match('/unique constraint "(\w+)"/', $violation->getMessage(), $found)) {
            $key = 'conflict.'.$found[1];
            $detail = $this->translator->trans($key, [], 'exceptions');
            if ($detail !== $key) {
                return $detail;
            }
        }

        return $this->translator->trans(self::GENERIC, [], 'exceptions');
    }
}
