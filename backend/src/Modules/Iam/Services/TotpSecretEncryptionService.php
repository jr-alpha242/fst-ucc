<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use RuntimeException;

class TotpSecretEncryptionService
{
    private string $encryptionKey;

    public function __construct(string $encodedKey)
    {
        if (!extension_loaded('sodium')) {
            throw new RuntimeException(
                'L extension Sodium est obligatoire pour la 2FA.'
            );
        }

        if ($encodedKey === '') {
            throw new RuntimeException(
                'La clÃ© de chiffrement 2FA est absente.'
            );
        }

        $key = base64_decode($encodedKey, true);

        if (
            $key === false ||
            strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES
        ) {
            throw new RuntimeException(
                'La clÃ© de chiffrement 2FA est invalide.'
            );
        }

        $this->encryptionKey = $key;
    }

    /**
     * Chiffre un secret TOTP.
     */
    public function encrypt(string $secret): string
    {
        if ($secret === '') {
            throw new RuntimeException(
                'Le secret TOTP ne peut pas Ãªtre vide.'
            );
        }

        $nonce = random_bytes(
            SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
        );

        $ciphertext = sodium_crypto_secretbox(
            $secret,
            $nonce,
            $this->encryptionKey
        );

        return base64_encode($nonce . $ciphertext);
    }

    /**
     * DÃ©chiffre un secret TOTP.
     */
    public function decrypt(string $encryptedSecret): string
    {
        $data = base64_decode($encryptedSecret, true);

        if (
            $data === false ||
            strlen($data) <
                SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
                + SODIUM_CRYPTO_SECRETBOX_MACBYTES
        ) {
            throw new RuntimeException(
                'Les donnÃ©es chiffrÃ©es sont invalides.'
            );
        }

        $nonce = substr(
            $data,
            0,
            SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
        );

        $ciphertext = substr(
            $data,
            SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
        );

        $secret = sodium_crypto_secretbox_open(
            $ciphertext,
            $nonce,
            $this->encryptionKey
        );

        if ($secret === false) {
            throw new RuntimeException(
                'Impossible de dÃ©chiffrer le secret TOTP.'
            );
        }

        return $secret;
    }
}
