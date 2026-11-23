<?php

ob_start();

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Modules\Iam\Services\SessionManager;

$session = new SessionManager();

try {
    $session->start();

    $test1 = session_status() === PHP_SESSION_ACTIVE;
    $test2 = !$session->isAuthenticated();
    $test3 = $session->getUser() === null;

    $session->logout();

    $test4 = session_status() === PHP_SESSION_NONE;

    ob_end_clean();

    echo "Démarrage de session : " . ($test1 ? "OK" : "ECHEC") . PHP_EOL;
    echo "Utilisateur non connecté : " . ($test2 ? "OK" : "ECHEC") . PHP_EOL;
    echo "Absence d'utilisateur en session : " . ($test3 ? "OK" : "ECHEC") . PHP_EOL;
    echo "Déconnexion : " . ($test4 ? "OK" : "ECHEC") . PHP_EOL;

} catch (Throwable $exception) {
    ob_end_clean();

    echo "Erreur : " . $exception->getMessage() . PHP_EOL;
}