<?php

use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;
use FstUcc\Backend\Modules\Iam\Services\TotpService;
use OTPHP\TOTP;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$encodedKey = $_ENV['APP_2FA_ENCRYPTION_KEY'] ?? '';

if ($encodedKey === '') {
    throw new RuntimeException('Clé de chiffrement absente.');
}

$encryptionService = new TotpSecretEncryptionService($encodedKey);
$totpService = new TotpService($encryptionService);

// Test 1 : génération du secret et des informations de configuration.
$setup = $totpService->generateSetup('compte-test@fst-ucc.cg');

if (
    empty($setup['secret']) ||
    empty($setup['secret_encrypted']) ||
    empty($setup['qr_code_data_uri'])
) {
    throw new RuntimeException('Échec de la génération des informations 2FA.');
}

echo "1. Génération du secret TOTP : OK" . PHP_EOL;

// Test 2 : chiffrement et déchiffrement.
$secretDechiffre = $encryptionService->decrypt(
    $setup['secret_encrypted']
);

if ($secretDechiffre !== $setup['secret']) {
    throw new RuntimeException('Échec du chiffrement ou du déchiffrement.');
}

echo "2. Chiffrement et déchiffrement : OK" . PHP_EOL;

// Test 3 : vérification du véritable fichier PNG contenu dans la Data URI.
$prefix = 'data:image/png;base64,';

if (!str_starts_with($setup['qr_code_data_uri'], $prefix)) {
    throw new RuntimeException('Le QR Code ne possède pas le format PNG attendu.');
}

$pngData = base64_decode(
    substr($setup['qr_code_data_uri'], strlen($prefix)),
    true
);

if (
    $pngData === false ||
    substr($pngData, 0, 8) !== "\x89PNG\r\n\x1a\n"
) {
    throw new RuntimeException('Le contenu du QR Code n’est pas un PNG valide.');
}

echo "3. Génération du QR Code PNG : OK" . PHP_EOL;

// Test 4 : génération d'un code valide et vérification.
$totp = TOTP::createFromSecret($setup['secret'])
    ->withPeriod(30)
    ->withDigits(6)
    ->withDigest('sha1');

$code = $totp->now();

if (!$totpService->verifyCode($setup['secret'], $code)) {
    throw new RuntimeException('Le code TOTP valide a été refusé.');
}

echo "4. Vérification d'un code TOTP valide : OK" . PHP_EOL;

// Test 5 : rejet d'un code mal formé.
if ($totpService->verifyCode($setup['secret'], 'ABC123')) {
    throw new RuntimeException('Un code mal formé a été accepté.');
}

echo "5. Rejet d'un code mal formé : OK" . PHP_EOL;

echo PHP_EOL . "Tous les tests TOTP sont réussis." . PHP_EOL;