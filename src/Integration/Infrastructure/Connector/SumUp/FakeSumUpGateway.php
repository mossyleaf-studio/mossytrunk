<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\SumUp;

use App\Integration\Application\ExternalSale;
use App\Integration\Application\UnreadableSale;
use App\Integration\Infrastructure\Connector\ReadableSale;
use App\Shared\Infrastructure\Http\Json;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

final class FakeSumUpGateway implements SumUpGateway, ResetInterface
{
    /** @var list<ExternalSale|UnreadableSale>|null */
    private ?array $transactions = null;

    private ?\DateTimeImmutable $paymentsSince = null;

    private int $paymentsServed = 0;

    private int $calls = 0;

    public function __construct(
        private readonly SumUpPayloadMapper $mapper,
        #[Autowire('%kernel.project_dir%/tests/Fixtures/sumup/transactions.json')]
        private readonly string $fixture,
    ) {
    }

    public function reset(): void
    {
        $this->transactions = null;
        $this->paymentsSince = null;
        $this->paymentsServed = 0;
        $this->calls = 0;
    }

    /**
     * @param list<ExternalSale|UnreadableSale> $transactions
     */
    public function willReturn(array $transactions): void
    {
        $this->transactions = $transactions;
    }

    public function paymentsSince(): ?\DateTimeImmutable
    {
        return $this->paymentsSince;
    }

    public function calls(): int
    {
        return $this->calls;
    }

    public function paymentsServed(): int
    {
        return $this->paymentsServed;
    }

    public function successfulPayments(SumUpCredentials $credentials, ?\DateTimeImmutable $since): iterable
    {
        ++$this->calls;
        $this->paymentsSince = $since;
        $sales = array_values(array_filter($this->allPayments(), static fn (ExternalSale|UnreadableSale $sale): bool => $sale instanceof UnreadableSale || null === $since || $sale->placedAt >= $since));
        $this->paymentsServed = \count($sales);

        return $sales;
    }

    /**
     * @return list<ExternalSale|UnreadableSale>
     */
    private function allPayments(): array
    {
        if (null !== $this->transactions) {
            return $this->transactions;
        }

        $payload = json_decode((string) file_get_contents($this->fixture), true, flags: \JSON_THROW_ON_ERROR);

        $terminalPayments = array_filter(Json::objects(Json::object($payload)['items'] ?? []), fn (array $item): bool => !$this->mapper->paidOnline($item));

        return array_map(fn (array $payment): ExternalSale|UnreadableSale => ReadableSale::of($this->mapper->sale(...), $payment, 'transaction_code'), array_values($terminalPayments));
    }
}
