<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Evaluation\Services;

use RuntimeException;

final class AnonymatEncryptionService
{
    private readonly string $key;

    public function __construct(string $encodedKey)
    {
        $key = base64_decode($encodedKey, true);
        if (
            $key === false
            || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES
        ) {
            throw new RuntimeException(
                'La clé de chiffrement des correspondances d’anonymat est invalide.'
            );
        }
        $this->key = $key;
    }

    public function encrypt(string $plainText): string
    {
        if ($plainText === '') {
            throw new RuntimeException('Valeur à chiffrer invalide.');
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox(
            $plainText,
            $nonce,
            $this->key
        );
        $payload = $nonce . $ciphertext;
        return base64_encode($payload);
    }

    public function decrypt(string $encryptedValue): string
    {
        $payload = base64_decode($encryptedValue, true);
        if (
            $payload === false
            || strlen($payload) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
        ) {
            throw new RuntimeException('Correspondance d’anonymat illisible.');
        }
        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plainText = sodium_crypto_secretbox_open(
            $ciphertext,
            $nonce,
            $this->key
        );
        if ($plainText === false) {
            throw new RuntimeException('Impossible de déchiffrer la correspondance d’anonymat.');
        }
        return $plainText;
    }
}
