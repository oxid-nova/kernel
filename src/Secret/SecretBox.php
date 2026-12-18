<?php

declare(strict_types=1);

namespace OxidNova\Kernel\Secret;

use SensitiveParameter;
use SodiumException;

/**
 * Encrypts the secrets that the platform keeps in its database, with the secret key of the installation
 * (PLATFORM_SECRET_KEY). A copy of the database alone does not show a secret.
 */
final readonly class SecretBox
{
    /** The form of the secret key: 32 bytes as hexadecimal text. */
    public const string KEY_FORMAT = '/^[0-9a-f]{64}$/D';

    public function __construct(#[SensitiveParameter] private string $key)
    {
    }

    /**
     * @return string the encrypted secret as text, for a database column
     */
    public function seal(#[SensitiveParameter] string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return sodium_bin2base64(
            $nonce . sodium_crypto_secretbox($secret, $nonce, $this->binaryKey()),
            SODIUM_BASE64_VARIANT_ORIGINAL,
        );
    }

    /**
     * @throws SecretNotReadable when the text was not sealed with the secret key of this installation
     */
    public function open(string $sealed): string
    {
        try {
            $bytes = sodium_base642bin($sealed, SODIUM_BASE64_VARIANT_ORIGINAL);
            $nonce = substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $secret = sodium_crypto_secretbox_open(substr($bytes, strlen($nonce)), $nonce, $this->binaryKey());
        } catch (SodiumException) {
            $secret = false;
        }
        if ($secret === false) {
            throw new SecretNotReadable();
        }

        return $secret;
    }

    private function binaryKey(): string
    {
        return sodium_hex2bin($this->key);
    }
}
