<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Services;

use FstUcc\Backend\Modules\Candidature\Repositories\ProfilCandidatRepository;
use DomainException;

final class ProfilCandidatService
{
    private const SERIES_BAC = [
        'C', 'D', 'E', 'F', 'S', 'H'
    ];

    private const STATUTS_SCOLAIRES = [
        'TITULAIRE_BAC',
        'ELEVE_TERMINALE'
    ];

    public function __construct(
        private ProfilCandidatRepository $repository
    ) {
    }

    /**
     * Consulte le profil du candidat connecté.
     */
    public function getMyProfile(int $userId): array
    {
        $profile = $this->repository->findByUserId($userId);

        if ($profile === null) {
            throw new DomainException(
                'Aucun profil candidat n’est associé à votre compte.'
            );
        }

        return $profile;
    }

    /**
     * Modifie les informations personnelles et scolaires.
     */
    public function updateMyProfile(
        int $userId,
        array $data
    ): array {
        if ($userId <= 0) {
            throw new DomainException(
                'Identifiant utilisateur invalide.'
            );
        }

        $profile = $this->repository->findByUserId($userId);

        if ($profile === null) {
            throw new DomainException(
                'Aucun profil candidat n’est associé à votre compte.'
            );
        }

        $candidateId = (int) $profile['id_candidat'];

        $nom = trim((string) ($data['nom'] ?? ''));
        $prenom = trim((string) ($data['prenom'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $telephone = trim((string) ($data['telephone'] ?? ''));
        $dateNaissance = trim(
            (string) ($data['date_naissance'] ?? '')
        );
        $lieuNaissance = trim(
            (string) ($data['lieu_naissance'] ?? '')
        );
        $serieBac = strtoupper(
            trim((string) ($data['serie_bac'] ?? ''))
        );
        $statutScolaire = strtoupper(
            trim((string) ($data['statut_scolaire'] ?? ''))
        );

        // Validation du nom.
        if (
            $nom === ''
            || mb_strlen($nom) > 100
        ) {
            throw new DomainException(
                'Le nom est obligatoire et ne doit pas dépasser 100 caractères.'
            );
        }

        // Validation du prénom.
        if (
            $prenom === ''
            || mb_strlen($prenom) > 100
        ) {
            throw new DomainException(
                'Le prénom est obligatoire et ne doit pas dépasser 100 caractères.'
            );
        }

        // Validation de l'adresse e-mail.
        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 150
        ) {
            throw new DomainException(
                'Veuillez fournir une adresse e-mail valide.'
            );
        }

        // Validation du téléphone.
        if (mb_strlen($telephone) > 30) {
            throw new DomainException(
                'Le numéro de téléphone ne doit pas dépasser 30 caractères.'
            );
        }

        // Validation de la date de naissance.
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $dateNaissance
        );

        $dateErrors = \DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || $date->format('Y-m-d') !== $dateNaissance
            || (
                $dateErrors !== false
                && (
                    $dateErrors['warning_count'] > 0
                    || $dateErrors['error_count'] > 0
                )
            )
            || $date >= new \DateTimeImmutable('today')
        ) {
            throw new DomainException(
                'La date de naissance est invalide.'
            );
        }

        // Validation du lieu de naissance.
        if (
            $lieuNaissance === ''
            || mb_strlen($lieuNaissance) > 150
        ) {
            throw new DomainException(
                'Le lieu de naissance est obligatoire et ne doit pas dépasser 150 caractères.'
            );
        }

        // Validation de la série du baccalauréat.
        if (!in_array($serieBac, self::SERIES_BAC, true)) {
            throw new DomainException(
                'La série du baccalauréat sélectionnée est invalide.'
            );
        }

        // Validation du statut scolaire.
        if (
            !in_array(
                $statutScolaire,
                self::STATUTS_SCOLAIRES,
                true
            )
        ) {
            throw new DomainException(
                'Le statut scolaire sélectionné est invalide.'
            );
        }

        // Vérification de l'unicité de l'adresse e-mail.
        if (
            $this->repository->emailExistsForAnotherUser(
                $email,
                $userId
            )
            || $this->repository->emailExistsForAnotherCandidate(
                $email,
                $candidateId
            )
        ) {
            throw new DomainException(
                'Cette adresse e-mail est déjà utilisée par un autre compte.'
            );
        }

        $this->repository->updateProfile(
            $userId,
            $candidateId,
            [
                'nom' => $nom,
                'prenom' => $prenom,
                'email' => $email,
                'telephone' => $telephone !== ''
                    ? $telephone
                    : null,
                'date_naissance' => $dateNaissance,
                'lieu_naissance' => $lieuNaissance,
                'serie_bac' => $serieBac,
                'statut_scolaire' => $statutScolaire
            ]
        );

        return $this->getMyProfile($userId);
    }
}
