<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Api;

use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class NumericOverflowListener
{
    private const string NUMERIC_VALUE_OUT_OF_RANGE = '22003';

    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!$this->overflows($event->getThrowable())) {
            return;
        }

        $event->setResponse(new ProblemResponse(
            $this->translator->trans('problem.business_rule'),
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $this->translator->trans('amount.out_of_range', [], 'exceptions'),
        ));
    }

    private function overflows(\Throwable $throwable): bool
    {
        for ($cause = $throwable; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof DriverException && self::NUMERIC_VALUE_OUT_OF_RANGE === $cause->getSQLState()) {
                return true;
            }
        }

        return false;
    }
}
