<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Modules\Iam\Validators\AuthValidator;

$validator = new AuthValidator();

$tests = [];

$tests['Identifiant générique accepté'] =
    $validator->validateLogin([
        'identifiant_connexion' => 'agent_centre_01',
        'password' => 'Motdepasse123!'
    ]);

$tests['Identifiants vides refusés'] =
    !$validator->validateLogin([
        'identifiant_connexion' => '',
        'password' => ''
    ]);

$tests['Identifiant de type tableau refusé'] =
    !$validator->validateLogin([
        'identifiant_connexion' => ['agent'],
        'password' => 'Motdepasse123!'
    ]);

$tests['Nouveau mot de passe valide'] =
    $validator->validateNewPassword([
        'password' => 'Motdepasse123!'
    ]);

$tests['Nouveau mot de passe faible refusé'] =
    !$validator->validateNewPassword([
        'password' => 'abc'
    ]);

foreach ($tests as $label => $result) {
    echo $label . ' : ' . ($result ? 'OK' : 'ECHEC') . PHP_EOL;
}

echo PHP_EOL;

echo count(array_filter($tests))
    . '/' . count($tests)
    . " tests réussis." . PHP_EOL;