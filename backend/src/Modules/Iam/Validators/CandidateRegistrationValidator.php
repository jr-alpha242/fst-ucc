<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Validators;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class CandidateRegistrationValidator
{
    public const BAC_SERIES = [
        'A',
        'C',
        'D',
        'E',
        'F1',
        'F2',
        'F3',
        'F4',
        'F7',
        'G1',
        'G2',
        'G3'
    ];

    public static function validate(array $data): array
    {
        $required = [
            'identifiant_connexion',
            'email',
            'password',
            'nom',
            'prenom',
            'date_naissance',
            'lieu_naissance',
            'serie_bac',
            'statut_scolaire',
            'sexe'
        ];

        foreach ($required as $field) {
            if (
                !isset($data[$field])
                || !is_string($data[$field])
                || trim($data[$field]) === ''
            ) {
                throw new InvalidArgumentException(
                    'Tous les champs obligatoires doivent être renseignés.'
                );
            }
        }

        $normalized = $data;
        $normalized['identifiant_connexion'] = trim($data['identifiant_connexion']);
        $normalized['email'] = strtolower(trim($data['email']));
        $normalized['nom'] = self::validateName($data['nom'], 'nom');
        $normalized['prenom'] = self::validateName($data['prenom'], 'prénom');
        $normalized['lieu_naissance'] = self::validatePlace($data['lieu_naissance']);
        $normalized['serie_bac'] = strtoupper(trim($data['serie_bac']));
        $normalized['statut_scolaire'] = strtoupper(trim($data['statut_scolaire']));
        $normalized['sexe'] = strtoupper(trim($data['sexe']));

        if (!filter_var($normalized['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Adresse e-mail invalide.');
        }

        if (!preg_match('/^[\p{L}\p{N}._-]{3,100}$/u', $normalized['identifiant_connexion'])) {
            throw new InvalidArgumentException(
                'L’identifiant doit contenir 3 à 100 caractères valides.'
            );
        }

        self::validateBirthDate($data['date_naissance']);
        self::validatePhone($data['telephone'] ?? '');

        if (!in_array($normalized['sexe'], ['FEMININ', 'MASCULIN'], true)) {
            throw new InvalidArgumentException('Veuillez sélectionner un sexe valide.');
        }

        if (
            !in_array(
                $normalized['statut_scolaire'],
                ['TITULAIRE_BAC', 'ELEVE_TERMINALE'],
                true
            )
        ) {
            throw new InvalidArgumentException('Le statut scolaire sélectionné est invalide.');
        }

        $equivalent = isset($data['serie_bac_equivalente'])
            && is_string($data['serie_bac_equivalente'])
            ? trim($data['serie_bac_equivalente'])
            : '';

        if ($normalized['serie_bac'] === 'EQUIVALENTE') {
            if (!preg_match('/^[\p{L}\p{N} .()\/-]{2,50}$/u', $equivalent)) {
                throw new InvalidArgumentException(
                    'Précisez l’intitulé de votre série équivalente.'
                );
            }

            $normalized['serie_bac_equivalente'] = $equivalent;
        } elseif (in_array($normalized['serie_bac'], self::BAC_SERIES, true)) {
            $normalized['serie_bac_equivalente'] = null;
        } else {
            throw new InvalidArgumentException('Veuillez sélectionner une série de Bac valide.');
        }

        return $normalized;
    }

    private static function validateName(string $value, string $label): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if (
            mb_strlen($name) < 2
            || mb_strlen($name) > 100
            || !preg_match('/^\p{L}+(?:[ \'\x{2019}-]\p{L}+)*$/u', $name)
            || preg_match('/[bcdfghjklmnpqrstvwxz]{3}/i', $name)
            || preg_match('/(.)\1{2}/u', $name)
        ) {
            throw new InvalidArgumentException(
                'Le ' . $label . ' saisi n’est pas valide.'
            );
        }

        return $name;
    }

    private static function validatePlace(string $value): string
    {
        $place = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if (
            mb_strlen($place) < 2
            || mb_strlen($place) > 150
            || !preg_match('/^[\p{L}]+(?:[ \'\x{2019}-][\p{L}]+)*$/u', $place)
        ) {
            throw new InvalidArgumentException(
                'Le lieu de naissance doit contenir un nom de ville ou de localité valide.'
            );
        }

        return $place;
    }

    private static function validateBirthDate(string $value): void
    {
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value,
            new DateTimeZone('Africa/Brazzaville')
        );
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            throw new InvalidArgumentException('La date de naissance est invalide.');
        }

        $today = new DateTimeImmutable(
            'today',
            new DateTimeZone('Africa/Brazzaville')
        );
        $minimumBirthDate = $today->modify('-16 years');

        if ($date > $today) {
            throw new InvalidArgumentException(
                'La date de naissance ne peut pas être dans le futur.'
            );
        }

        if ($date > $minimumBirthDate) {
            throw new InvalidArgumentException(
                'Vous devez avoir au moins 16 ans pour créer un compte.'
            );
        }
    }

    private static function validatePhone(mixed $value): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }

        $phone = trim($value);
        $digits = preg_replace('/\D/', '', $phone);

        if (
            !preg_match('/^\+?[0-9()\s.-]+$/', $phone)
            || $digits === null
            || strlen($digits) < 8
            || strlen($digits) > 15
        ) {
            throw new InvalidArgumentException(
                'Le numéro de téléphone doit contenir entre 8 et 15 chiffres.'
            );
        }
    }
}
