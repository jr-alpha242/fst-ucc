
<?php

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Core\Validator;
use FstUcc\Backend\Modules\Iam\Validators\AuthValidator;

// Test 1 : données valides
$auth = new AuthValidator();

$result = $auth->validateLogin([
    'email' => 'candidat@fst-ucc.cg',
    'password' => 'MonMotDePasse'
]);

echo "Connexion valide : ";
echo $result ? "OK\n" : "ECHEC\n";

// Test 2 : adresse invalide
$result = $auth->validateLogin([
    'email' => 'adresse-invalide',
    'password' => 'motdepasse'
]);

echo "Adresse invalide rejetée : ";
echo !$result ? "OK\n" : "ECHEC\n";

// Test 3 : tableau envoyé comme adresse
$result = $auth->validateLogin([
    'email' => ['email'],
    'password' => 'motdepasse'
]);

echo "Type incorrect rejeté : ";
echo !$result ? "OK\n" : "ECHEC\n";

// Test 4 : mot de passe fort
$result = $auth->validateNewPassword([
    'password' => 'MonMotDePasse123!'
]);

echo "Mot de passe fort : ";
echo $result ? "OK\n" : "ECHEC\n";

// Test 5 : mot de passe faible
$result = $auth->validateNewPassword([
    'password' => 'abc'
]);

echo "Mot de passe faible rejeté : ";
echo !$result ? "OK\n" : "ECHEC\n";

// Test 6 : Validator et longueur
$validator = new Validator();

$validator
    ->required('nom', 'Junior', 'Nom')
    ->minLength('nom', 'Junior', 3, 'Nom')
    ->maxLength('nom', 'Junior', 30, 'Nom');

echo "Validation générale : ";
echo $validator->isValid() ? "OK\n" : "ECHEC\n";
