<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Modules\Iam\Validators\CandidateProfileMatcher;

$candidate = [
    'nom' => 'Mabiala',
    'prenom' => 'Jean-Pierre',
    'sexe' => 'MASCULIN',
    'date_naissance' => '2000-02-03',
    'lieu_naissance' => 'Brazzaville',
    'serie_bac' => 'D',
    'serie_bac_equivalente' => null,
    'statut_scolaire' => 'TITULAIRE_BAC'
];

$equivalentRegistration = $candidate;
$equivalentRegistration['nom'] = '  Mabiala ';
$equivalentRegistration['lieu_naissance'] = ' Brazzaville ';

$differentNameCase = $candidate;
$differentNameCase['nom'] = 'MABIALA';

$differentDate = $candidate;
$differentDate['date_naissance'] = '2000-02-04';

$differentSeries = $candidate;
$differentSeries['serie_bac'] = 'C';

$tests = [
    'Profil équivalent après normalisation des espaces reconnu' =>
        CandidateProfileMatcher::matches($candidate, $equivalentRegistration),
    'Casse différente du nom rejetée' =>
        !CandidateProfileMatcher::matches($candidate, $differentNameCase),
    'Date de naissance différente rejetée' =>
        !CandidateProfileMatcher::matches($candidate, $differentDate),
    'Série du Bac différente rejetée' =>
        !CandidateProfileMatcher::matches($candidate, $differentSeries),
    'Profil incomplet rejeté' =>
        !CandidateProfileMatcher::matches($candidate, ['nom' => 'Mabiala'])
];

$failed = 0;
foreach ($tests as $label => $passed) {
    echo ($passed ? '[OK] ' : '[ÉCHEC] ') . $label . PHP_EOL;
    $failed += $passed ? 0 : 1;
}

echo count($tests) - $failed . '/' . count($tests) . ' tests réussis.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
