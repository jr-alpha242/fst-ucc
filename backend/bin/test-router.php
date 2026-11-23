<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Core\Router;
use FstUcc\Backend\Core\Request;

$request = new Request();

$router = new Router($request);

$router->get('/test', function (Request $receivedRequest) use ($request) {

    if ($receivedRequest === $request) {
        echo "La même instance de Request a été transmise.\n";
    } else {
        echo "ERREUR : une autre instance a été transmise.\n";
    }
});

// Vérification de l'instance transmise au gestionnaire.
// Le test appelle directement le gestionnaire dans un prochain test HTTP.
echo "Le routeur a été initialisé avec une instance de Request.\n";