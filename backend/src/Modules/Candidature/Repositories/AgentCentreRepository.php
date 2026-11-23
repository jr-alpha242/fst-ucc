<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Repositories;

use PDO;

final class AgentCentreRepository
{
    public function __construct(
        private readonly PDO $database
    ) {
    }

    public function findCandidateByEmail(string $email): ?array
    {
        $statement = $this->database->prepare("
            SELECT id_candidat, id_utilisateur, identifiant, email
            FROM candidats
            WHERE email = :email
            LIMIT 1
        ");

        $statement->execute(['email' => $email]);

        $candidate = $statement->fetch(PDO::FETCH_ASSOC);

        return $candidate === false ? null : $candidate;
    }

    public function createCandidate(array $data): int
    {
        $statement = $this->database->prepare("
            INSERT INTO candidats (
                id_utilisateur,
                identifiant,
                nom,
                prenom,
                email,
                telephone,
                date_naissance,
                lieu_naissance,
                serie_bac,
                statut_scolaire
            ) VALUES (
                NULL,
                :identifiant,
                :nom,
                :prenom,
                :email,
                :telephone,
                :date_naissance,
                :lieu_naissance,
                :serie_bac,
                :statut_scolaire
            )
        ");

        $statement->execute($data);

        return (int) $this->database->lastInsertId();
    }

    public function filiereExists(int $filiereId): bool
    {
        $statement = $this->database->prepare("
            SELECT 1
            FROM filieres
            WHERE id_filiere = :id
            LIMIT 1
        ");

        $statement->execute(['id' => $filiereId]);

        return $statement->fetchColumn() !== false;
    }

    public function getSessionAcademicYear(int $sessionId): ?string
    {
        $statement = $this->database->prepare("
            SELECT annee_academique
            FROM sessions_admission
            WHERE id_session = :id
            LIMIT 1
        ");

        $statement->execute(['id' => $sessionId]);

        $year = $statement->fetchColumn();

        return $year === false ? null : (string) $year;
    }

    public function candidatureExists(
        int $candidateId,
        int $sessionId
    ): bool {
        $statement = $this->database->prepare("
            SELECT 1
            FROM candidatures
            WHERE id_candidat = :candidate
              AND id_session = :session
            LIMIT 1
        ");

        $statement->execute([
            'candidate' => $candidateId,
            'session' => $sessionId
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function createCandidature(
        string $number,
        int $candidateId,
        int $filiereId,
        int $sessionId
    ): int {
        $statement = $this->database->prepare("
            INSERT INTO candidatures (
                numero_candidature,
                id_candidat,
                id_filiere,
                id_session
            ) VALUES (
                :number,
                :candidate,
                :filiere,
                :session
            )
        ");

        $statement->execute([
            'number' => $number,
            'candidate' => $candidateId,
            'filiere' => $filiereId,
            'session' => $sessionId
        ]);

        return (int) $this->database->lastInsertId();
    }

    public function createDossier(
        string $number,
        int $candidatureId
    ): int {
        $statement = $this->database->prepare("
            INSERT INTO dossiers_candidature (
                numero_dossier,
                id_candidature
            ) VALUES (
                :number,
                :candidature
            )
        ");

        $statement->execute([
            'number' => $number,
            'candidature' => $candidatureId
        ]);

        return (int) $this->database->lastInsertId();
    }

    public function createPhysicalDeposit(
        int $candidatureId,
        int $centerId
    ): void {
        $statement = $this->database->prepare("
            INSERT INTO depots (
                date_depot,
                mode_depot,
                id_candidature,
                id_centre
            ) VALUES (
                NOW(),
                'PHYSIQUE',
                :candidature,
                :centre
            )
        ");

        $statement->execute([
            'candidature' => $candidatureId,
            'centre' => $centerId
        ]);
    }
}
