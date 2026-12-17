<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Crypto;

use App\Identity\Application\Workspace\SecretCipher;
use App\Identity\Domain\SecretName;
use App\Identity\Domain\Workspace;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class SodiumSecretCipher implements SecretCipher
{
    private const string LEGACY_VERSION = 'v1:';
    private const string VERSION = 'v2:';

    public function __construct(
        #[Autowire(env: 'APP_ENCRYPTION_KEY')]
        private string $base64Key,
    ) {
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretbox_keygen());
    }

    public function encrypt(string $plaintext, Workspace $workspace, SecretName $name): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $this->boundTo($workspace, $name), $nonce, $this->key());

        return self::VERSION.base64_encode($nonce.$sealed);
    }

    public function decrypt(string $ciphertext, Workspace $workspace, SecretName $name): string
    {
        if (str_starts_with($ciphertext, self::LEGACY_VERSION)) {
            return $this->open($ciphertext, self::LEGACY_VERSION, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES, static fn (string $sealed, string $nonce, string $key): string|false => sodium_crypto_secretbox_open($sealed, $nonce, $key));
        }

        if (!str_starts_with($ciphertext, self::VERSION)) {
            throw new \RuntimeException('Unknown secret format.');
        }

        $binding = $this->boundTo($workspace, $name);

        return $this->open($ciphertext, self::VERSION, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES, static fn (string $sealed, string $nonce, string $key): string|false => sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($sealed, $binding, $nonce, $key));
    }

    private function boundTo(Workspace $workspace, SecretName $name): string
    {
        return $workspace->id()->toRfc4122().':'.$name->value;
    }

    /**
     * @param \Closure(string, string, string): (string|false) $opener
     */
    private function open(string $ciphertext, string $version, int $nonceBytes, \Closure $opener): string
    {
        $payload = base64_decode(substr($ciphertext, \strlen($version)), true);
        if (false === $payload || \strlen($payload) <= $nonceBytes) {
            throw new \RuntimeException('Corrupted secret.');
        }

        $plaintext = $opener(substr($payload, $nonceBytes), substr($payload, 0, $nonceBytes), $this->key());
        if (false === $plaintext) {
            throw new \RuntimeException('Secret cannot be decrypted with the current APP_ENCRYPTION_KEY, workspace and name.');
        }

        return $plaintext;
    }

    private function key(): string
    {
        $key = base64_decode($this->base64Key, true);
        if (false === $key || \SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== \strlen($key)) {
            throw new \RuntimeException('APP_ENCRYPTION_KEY must be 32 bytes encoded in base64 (php bin/console app:encryption:generate-key).');
        }

        return $key;
    }
}
