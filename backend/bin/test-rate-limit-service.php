
<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Core\Security\RateLimitService;

try {
    // Initialisation de l'environnement.
    AppBootstrap::boot();

    // Récupération de la connexion PDO.
    $database = Database::getMetierConnection();

    // Récupération de la clé secrète.
    $secretKey = $_ENV['APP_RATE_LIMIT_KEY'] ?? '';

    // Création du service.
    $rateLimitService = new RateLimitService(
        $database,
        $secretKey
    );

    // Identifiant fictif unique pour ce test.
    $testIdentifier = '__TEST_RATE_LIMIT__' . bin2hex(random_bytes(8));

    $action = 'CONNEXION';
    $target = 'IDENTIFIANT';

    echo "========================================\n";
    echo " TEST DU RATE LIMIT SERVICE\n";
    echo "========================================\n\n";

    try {
        // Vérification initiale.
        if (
            $rateLimitService->isBlocked(
                $action,
                $target,
                $testIdentifier
            )
        ) {
            throw new RuntimeException(
                'La cible est bloquée avant le test.'
            );
        }

        echo "[OK] Aucune cible bloquée au départ.\n";

        // Enregistrement de cinq échecs.
        for ($i = 1; $i <= 5; $i++) {
            $rateLimitService->recordFailure(
                $action,
                $target,
                $testIdentifier,
                5,
                900,
                60
            );

            echo "[OK] Tentative échouée enregistrée : {$i}/5\n";
        }

        // Vérification du blocage.
        $blocked = $rateLimitService->isBlocked(
            $action,
            $target,
            $testIdentifier
        );

        if (!$blocked) {
            throw new RuntimeException(
                'Le blocage ne s’est pas déclenché après cinq échecs.'
            );
        }

        echo "[OK] Le blocage est bien déclenché.\n";

        // Réinitialisation.
        $rateLimitService->reset(
            $action,
            $target,
            $testIdentifier
        );

        echo "[OK] Le compteur a été réinitialisé.\n";

        // Vérification après réinitialisation.
        $blockedAfterReset = $rateLimitService->isBlocked(
            $action,
            $target,
            $testIdentifier
        );

        if ($blockedAfterReset) {
            throw new RuntimeException(
                'La cible reste bloquée après réinitialisation.'
            );
        }

        echo "[OK] Le blocage a bien disparu.\n";

        echo "\n========================================\n";
        echo " TEST TERMINE AVEC SUCCES\n";
        echo "========================================\n";

    } finally {
        // Nettoyage de la donnée de test.
        $rateLimitService->reset(
            $action,
            $target,
            $testIdentifier
        );
    }

} catch (Throwable $exception) {
    echo "\n[ERREUR] " . $exception->getMessage() . "\n";
    exit(1);
}
