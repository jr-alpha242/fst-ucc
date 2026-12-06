<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Validators;

final class CandidateProfileMatcher
{
    public static function matches(array $candidate, array $registration): bool
    {
        foreach (['nom', 'prenom', 'sexe', 'lieu_naissance', 'serie_bac', 'statut_scolaire'] as $field) {
            if (self::normalize($candidate[$field] ?? '') !== self::normalize($registration[$field] ?? '')) {
                return false;
            }
        }

        if (
            self::normalizeDate($candidate['date_naissance'] ?? '')
            !== self::normalizeDate($registration['date_naissance'] ?? '')
        ) {
            return false;
        }

        $candidatePhone = self::normalizePhone($candidate['telephone'] ?? '');
        $registrationPhone = self::normalizePhone($registration['telephone'] ?? '');
        if ($candidatePhone !== '' && $registrationPhone !== '' && $candidatePhone !== $registrationPhone) {
            return false;
        }

        $candidateEquivalent = self::normalize($candidate['serie_bac_equivalente'] ?? '');
        $registrationEquivalent = self::normalize($registration['serie_bac_equivalente'] ?? '');
        if (
            $candidateEquivalent !== ''
            && $registrationEquivalent !== ''
            && $candidateEquivalent !== $registrationEquivalent
        ) {
            return false;
        }

        return true;
    }

    private static function normalize(mixed $value): string
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''), 'UTF-8');
        $transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);
        $normalized = is_string($transliterated) ? $transliterated : $normalized;
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $normalized) ?? '');
    }

    private static function normalizeDate(mixed $value): string
    {
        $date = trim((string) $value);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $date, $matches) === 1) {
            return $matches[1];
        }
        return '';
    }

    private static function normalizePhone(mixed $value): string
    {
        return preg_replace('/\D+/', '', (string) $value) ?? '';
    }
}
