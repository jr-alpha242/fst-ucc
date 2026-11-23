<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;

$request = new Request();

try {
    Response::success(
        'Lecture du corps de la requête réussie.',
        [
            'methode' => $request->getMethod(),
            'nom' => $request->input('nom'),
            'filiere' => $request->input('filiere'),
            'donnees' => $request->getBody()
        ]
    );
} catch (JsonException $exception) {
    Response::error(
        'Le JSON envoyé est invalide.',
        400
    );
}