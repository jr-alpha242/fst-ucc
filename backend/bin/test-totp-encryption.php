<?php

use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$encodedKey = $_ENV['APP_2FA_ENCRYPTION_KEY'] ?? '';

if ($encodedKey === '') {
    throw new RuntimeException(
        'La clé APP_2FA_ENCRYPTION_KEY est absente du fichier .env.'
    );
}

$service = new TotpSecretEncryptionService($encodedKey);

$secretOriginal = 'JBSWY3DPEHPK3PXP';

$secretChiffre = $service->encrypt($secretOriginal);
$secretDechiffre = $service->decrypt($secretChiffre);

if ($secretDechiffre !== $secretOriginal) {
    throw new RuntimeException('Échec du test de déchiffrement.');
}

echo "Chiffrement : OK" . PHP_EOL;
echo "Déchiffrement : OK" . PHP_EOL;
echo "Secret différent après chiffrement : "
    . ($secretChiffre !== $secretOriginal ? 'OK' : 'ÉCHEC')
    . PHP_EOL;

$donneesAlterees = base64_encode(str_repeat('A', 60));

try {
    $service->decrypt($donneesAlterees);
    echo "Détection des données altérées : ÉCHEC" . PHP_EOL;
} catch (RuntimeException $exception) {
    echo "Détection des données altérées : OK" . PHP_EOL;
}

echo PHP_EOL . "Tous les tests sont terminés." . PHP_EOL;