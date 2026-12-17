<?php

declare(strict_types=1);

namespace App\Integration\Domain;

use App\Identity\Domain\Workspace;
use App\Integration\Domain\Exception\InvalidSetting;
use App\Integration\Domain\Exception\UnknownService;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'service_connection')]
#[ORM\UniqueConstraint(name: 'service_connection_workspace_service', columns: ['workspace_id', 'service'])]
class ServiceConnection
{
    public const string SERVICE_PATTERN = '/^[a-z0-9]{2,32}$/';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 32)]
    private string $service;

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON)]
    private array $settings = [];

    #[ORM\Column(length: 16, enumType: SalesContext::class)]
    private SalesContext $salesContext;

    #[ORM\Column(length: 16, enumType: UnknownItems::class)]
    private UnknownItems $unknownItems;

    #[ORM\Embedded(class: Authorization::class, columnPrefix: false)]
    private Authorization $authorization;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $waitingSince = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /**
     * @param array<string, string> $settings
     */
    private function __construct(Workspace $workspace, string $service, array $settings, SalesContext $salesContext, UnknownItems $unknownItems, \DateTimeImmutable $now)
    {
        if (1 !== preg_match(self::SERVICE_PATTERN, $service) || 'manual' === $service) {
            throw new UnknownService($service);
        }

        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->service = $service;
        $this->createdAt = $now;
        $this->authorization = Authorization::none();
        $this->configure($settings);
        $this->choose($salesContext, $unknownItems);
    }

    /**
     * @param array<string, string> $settings
     */
    public static function create(Workspace $workspace, string $service, array $settings, SalesContext $salesContext, UnknownItems $unknownItems, \DateTimeImmutable $now): self
    {
        return new self($workspace, $service, $settings, $salesContext, $unknownItems, $now);
    }

    /**
     * @param array<string, string> $settings
     */
    public function configure(array $settings): void
    {
        $this->settings = self::cleaned($settings);
    }

    /**
     * @param array<string, string> $settings
     */
    public function wouldChangeWith(array $settings): bool
    {
        return self::cleaned($settings) !== $this->settings;
    }

    /**
     * @param array<string, string> $settings
     *
     * @return array<string, string>
     */
    private static function cleaned(array $settings): array
    {
        $cleaned = [];
        foreach ($settings as $name => $value) {
            if (1 !== preg_match('/^[a-z0-9_]{1,40}$/', $name)) {
                throw new InvalidSetting($name);
            }
            $value = trim($value);
            if ('' !== $value) {
                $cleaned[$name] = $value;
            }
        }
        ksort($cleaned);

        return $cleaned;
    }

    public function choose(SalesContext $salesContext, UnknownItems $unknownItems): void
    {
        $this->salesContext = $salesContext;
        $this->unknownItems = $unknownItems;
    }

    public function authorize(string $accountId, string $accountName, \DateTimeImmutable $tokenExpiresAt): void
    {
        $this->authorization = Authorization::of($accountId, $accountName, $tokenExpiresAt);
    }

    public function renewToken(\DateTimeImmutable $tokenExpiresAt): void
    {
        $this->authorization = $this->authorization->renewedUntil($tokenExpiresAt);
    }

    public function waitFrom(?\DateTimeImmutable $waitingSince): void
    {
        $this->waitingSince = $waitingSince;
    }

    public function revoke(): void
    {
        $this->authorization = Authorization::none();
    }

    public function isAuthorized(): bool
    {
        return $this->authorization->isGranted();
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    public function service(): string
    {
        return $this->service;
    }

    /**
     * @return array<string, string>
     */
    public function settings(): array
    {
        return $this->settings;
    }

    public function setting(string $name): ?string
    {
        return $this->settings[$name] ?? null;
    }

    public function salesContext(): SalesContext
    {
        return $this->salesContext;
    }

    public function unknownItems(): UnknownItems
    {
        return $this->unknownItems;
    }

    public function accountId(): ?string
    {
        return $this->authorization->accountId();
    }

    public function accountName(): ?string
    {
        return $this->authorization->accountName();
    }

    public function tokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->authorization->tokenExpiresAt();
    }

    public function waitingSince(): ?\DateTimeImmutable
    {
        return $this->waitingSince;
    }
}
