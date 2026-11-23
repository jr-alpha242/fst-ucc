<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Core\Request;

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/api/candidatures?session=2026';
$_SERVER['CONTENT_TYPE'] = 'application/json';
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer token-test';

$_GET = [
    'session' => '2026'
];

$_POST = [];

$request = new Request();

echo "Méthode HTTP : "
    . $request->getMethod() . PHP_EOL;

echo "URI : "
    . $request->getUri() . PHP_EOL;

echo "Paramètre session : "
    . $request->getQueryParams()['session'] . PHP_EOL;

echo "Type de contenu : "
    . $request->getContentType() . PHP_EOL;

echo "En-têtes HTTP :" . PHP_EOL;
print_r($request->getHeaders());

echo "Toutes les vérifications simulables ont été effectuées."
    . PHP_EOL;