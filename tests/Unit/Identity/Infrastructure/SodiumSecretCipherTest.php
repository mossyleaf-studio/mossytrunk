<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Domain\SecretName;
use App\Identity\Domain\Workspace;
use App\Identity\Infrastructure\Crypto\SodiumSecretCipher;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class SodiumSecretCipherTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $cipher = new SodiumSecretCipher(SodiumSecretCipher::generateKey());
        $name = SecretName::of('sumup', 'api_key');

        $ciphertext = $cipher->encrypt('sup_sk_secret', TestWorkspace::get(), $name);

        self::assertStringStartsWith('v2:', $ciphertext);
        self::assertStringNotContainsString('sup_sk_secret', $ciphertext);
        self::assertSame('sup_sk_secret', $cipher->decrypt($ciphertext, TestWorkspace::get(), $name));
    }

    public function testSameSecretEncryptsDifferentlyEachTime(): void
    {
        $cipher = new SodiumSecretCipher(SodiumSecretCipher::generateKey());
        $name = SecretName::of('sumup', 'api_key');

        self::assertNotSame(
            $cipher->encrypt('sup_sk_secret', TestWorkspace::get(), $name),
            $cipher->encrypt('sup_sk_secret', TestWorkspace::get(), $name),
        );
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $cipher = new SodiumSecretCipher(SodiumSecretCipher::generateKey());
        $name = SecretName::of('sumup', 'api_key');
        $payload = base64_decode(substr($cipher->encrypt('sup_sk_secret', TestWorkspace::get(), $name), 3));
        $payload[-1] = \chr(\ord($payload[-1]) ^ 1);

        $this->expectException(\RuntimeException::class);
        $cipher->decrypt('v2:'.base64_encode($payload), TestWorkspace::get(), $name);
    }

    public function testAnotherKeyCannotDecrypt(): void
    {
        $name = SecretName::of('sumup', 'api_key');
        $ciphertext = (new SodiumSecretCipher(SodiumSecretCipher::generateKey()))->encrypt('sup_sk_secret', TestWorkspace::get(), $name);

        $this->expectException(\RuntimeException::class);
        (new SodiumSecretCipher(SodiumSecretCipher::generateKey()))->decrypt($ciphertext, TestWorkspace::get(), $name);
    }

    public function testACiphertextMovedToAnotherWorkspaceCannotDecrypt(): void
    {
        $cipher = new SodiumSecretCipher(SodiumSecretCipher::generateKey());
        $name = SecretName::of('sumup', 'api_key');
        $ciphertext = $cipher->encrypt('sup_sk_secret', TestWorkspace::get(), $name);

        $this->expectException(\RuntimeException::class);
        $cipher->decrypt($ciphertext, Workspace::create('Autre atelier', TestMoment::get()), $name);
    }

    public function testACiphertextMovedToAnotherNameCannotDecrypt(): void
    {
        $cipher = new SodiumSecretCipher(SodiumSecretCipher::generateKey());
        $ciphertext = $cipher->encrypt('sup_sk_secret', TestWorkspace::get(), SecretName::of('sumup', 'api_key'));

        $this->expectException(\RuntimeException::class);
        $cipher->decrypt($ciphertext, TestWorkspace::get(), SecretName::of('etsy', 'refresh_token'));
    }

    public function testAnOldFormatSecretIsRefusedLikeAnyUnreadableValue(): void
    {
        $key = sodium_crypto_secretbox_keygen();
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $old = 'v1:'.base64_encode($nonce.sodium_crypto_secretbox('sup_sk_secret', $nonce, $key));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unknown secret format.');
        (new SodiumSecretCipher(base64_encode($key)))->decrypt($old, TestWorkspace::get(), SecretName::of('sumup', 'api_key'));
    }

    public function testRejectsAMalformedKey(): void
    {
        $this->expectException(\RuntimeException::class);
        (new SodiumSecretCipher('too-short'))->encrypt('sup_sk_secret', TestWorkspace::get(), SecretName::of('sumup', 'api_key'));
    }
}
