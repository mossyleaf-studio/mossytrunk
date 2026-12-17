<?php

declare(strict_types=1);

namespace App\Accounting\Presentation\Api;

use App\Shared\Domain\DeclarationPeriodicity;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChoosePeriodicityPayload
{
    public function __construct(
        #[Assert\Choice(callback: [self::class, 'periodicities'], message: 'periodicity.invalid')]
        public string $periodicity = '',
    ) {
    }

    /**
     * @return list<string>
     */
    public static function periodicities(): array
    {
        return array_column(DeclarationPeriodicity::cases(), 'value');
    }

    public function chosen(): DeclarationPeriodicity
    {
        return DeclarationPeriodicity::from($this->periodicity);
    }
}
