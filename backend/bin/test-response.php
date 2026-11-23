<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Core\Response;

$test = $argv[1] ?? 'success';

if ($test === 'success') {
    Response::success(
        'Candidature enregistrée avec succès.',
        [
            'id' => 1,
            'filiere' => 'Génie Logiciel'
        ]
    );
}

if ($test === 'error') {
    Response::error(
        'Les données envoyées sont invalides.',
        400,
        [
            'nom' => 'Le nom est obligatoire.'
        ]
    );
}

if ($test === 'json') {
    Response::json([
        'application' => 'FST-UCC',
        'etat' => 'Fonctionnel'
    ]);
}

Response::error('Type de test inconnu.', 400);