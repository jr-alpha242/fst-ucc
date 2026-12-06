<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Modules\Iam\Validators\CandidateRegistrationValidator;

$valid = [
    'identifiant_connexion' => 'candidat.test',
    'email' => 'candidate@example.test',
    'password' => 'Candidat-Password-2026!',
    'nom' => 'Mabiala',
    'prenom' => 'Jean-Pierre',
    'date_naissance' => (new DateTimeImmutable('today', new DateTimeZone('Africa/Brazzaville')))
        ->modify('-18 years')
        ->format('Y-m-d'),
    'lieu_naissance' => 'Brazzaville',
    'serie_bac' => 'D',
    'serie_bac_equivalente' => '',
    'statut_scolaire' => 'TITULAIRE_BAC',
    'sexe' => 'MASCULIN',
    'telephone' => '+242 06 123 45 67'
];

$tests = [
    'Inscription valide acceptée' => static function () use ($valid): bool {
        return CandidateRegistrationValidator::validate($valid)['serie_bac'] === 'D';
    },
    'Nom contenant des chiffres refusé' => static function () use ($valid): bool {
        $data = $valid;
        $data['nom'] = 'Jean123';
        try {
            CandidateRegistrationValidator::validate($data);
        } catch (InvalidArgumentException) {
            return true;
        }
        return false;
    },
    'Nom manifestement incohérent refusé' => static function () use ($valid): bool {
        $data = $valid;
        $data['nom'] = 'evhahbvaelz';
        try {
            CandidateRegistrationValidator::validate($data);
        } catch (InvalidArgumentException) {
            return true;
        }
        return false;
    },
    'Âge inférieur à 16 ans refusé' => static function () use ($valid): bool {
        $data = $valid;
        $data['date_naissance'] = (new DateTimeImmutable('today', new DateTimeZone('Africa/Brazzaville')))
            ->modify('-15 years')
            ->format('Y-m-d');
        try {
            CandidateRegistrationValidator::validate($data);
        } catch (InvalidArgumentException) {
            return true;
        }
        return false;
    },
    'Date future refusée' => static function () use ($valid): bool {
        $data = $valid;
        $data['date_naissance'] = (new DateTimeImmutable('tomorrow', new DateTimeZone('Africa/Brazzaville')))
            ->format('Y-m-d');
        try {
            CandidateRegistrationValidator::validate($data);
        } catch (InvalidArgumentException) {
            return true;
        }
        return false;
    },
    'Date antérieure au 1er janvier 1950 refusée' => static function () use ($valid): bool {
        $data = $valid;
        $data['date_naissance'] = '1949-12-31';
        try {
            CandidateRegistrationValidator::validate($data);
        } catch (InvalidArgumentException) {
            return true;
        }
        return false;
    },
    'Date minimale du 1er janvier 1950 acceptée' => static function () use ($valid): bool {
        $data = $valid;
        $data['date_naissance'] = '1950-01-01';
        return CandidateRegistrationValidator::validate($data)['date_naissance']
            === '1950-01-01';
    },
    'Série équivalente requiert un intitulé' => static function () use ($valid): bool {
        $data = $valid;
        $data['serie_bac'] = 'EQUIVALENTE';
        try {
            CandidateRegistrationValidator::validate($data);
        } catch (InvalidArgumentException) {
            return true;
        }
        return false;
    },
    'Série équivalente accepte un intitulé' => static function () use ($valid): bool {
        $data = $valid;
        $data['serie_bac'] = 'EQUIVALENTE';
        $data['serie_bac_equivalente'] = 'Baccalauréat scientifique étranger';
        return CandidateRegistrationValidator::validate($data)['serie_bac_equivalente']
            === 'Baccalauréat scientifique étranger';
    },
    'Téléphone invalide refusé' => static function () use ($valid): bool {
        $data = $valid;
        $data['telephone'] = '06abc1234';
        try {
            CandidateRegistrationValidator::validate($data);
        } catch (InvalidArgumentException) {
            return true;
        }
        return false;
    }
];

$failed = 0;
foreach ($tests as $label => $test) {
    $passed = $test();
    echo ($passed ? '[OK] ' : '[ÉCHEC] ') . $label . PHP_EOL;
    $failed += $passed ? 0 : 1;
}

echo count($tests) - $failed . '/' . count($tests) . ' tests réussis.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
