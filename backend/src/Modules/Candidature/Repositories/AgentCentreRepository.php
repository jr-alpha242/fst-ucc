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
                sexe,
                serie_bac,
                serie_bac_equivalente,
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
                :sexe,
                :serie_bac,
                :serie_bac_equivalente,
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

    public function getSessionDepotWindow(int $sessionId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT date_debut_depot, date_limite_depot
             FROM sessions_admission
             WHERE id_session = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $sessionId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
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

    public function getDashboard(int $centerId): array
    {
        $summary = $this->database->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN c.etat_workflow = 'BROUILLON' THEN 1 ELSE 0 END) AS brouillons,
                SUM(CASE WHEN c.etat_workflow = 'SOUMIS' THEN 1 ELSE 0 END) AS soumis,
                SUM(CASE WHEN c.etat_workflow = 'A_CORRIGER' THEN 1 ELSE 0 END) AS a_regulariser,
                SUM(CASE WHEN c.etat_workflow = 'EN_VERIFICATION' THEN 1 ELSE 0 END) AS regularises,
                SUM(CASE WHEN c.etat_workflow = 'ELIGIBLE' THEN 1 ELSE 0 END) AS transmis
             FROM depots d
             INNER JOIN candidatures c ON c.id_candidature = d.id_candidature
             WHERE d.id_centre = :center"
        );
        $summary->execute(['center' => $centerId]);
        $row = $summary->fetch(PDO::FETCH_ASSOC) ?: [];

        $latest = $this->database->prepare(
            "SELECT c.id_candidature, c.numero_candidature, c.etat_workflow,
                    c.date_creation, ca.nom, ca.prenom, ca.email,
                    f.libelle AS filiere, s.libelle AS session,
                    d.date_depot
             FROM depots d
             INNER JOIN candidatures c ON c.id_candidature = d.id_candidature
             INNER JOIN candidats ca ON ca.id_candidat = c.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             WHERE d.id_centre = :center
             ORDER BY d.date_depot DESC, c.id_candidature DESC
             LIMIT 8"
        );
        $latest->execute(['center' => $centerId]);

        return [
            'total' => (int) ($row['total'] ?? 0),
            'brouillons' => (int) ($row['brouillons'] ?? 0),
            'soumis' => (int) ($row['soumis'] ?? 0),
            'a_regulariser' => (int) ($row['a_regulariser'] ?? 0),
            'dossiers_recus' => (int) ($row['total'] ?? 0),
            'en_attente' => (int) ($row['soumis'] ?? 0),
            'regularises' => (int) ($row['regularises'] ?? 0),
            'transmis' => (int) ($row['transmis'] ?? 0),
            'derniers_depots' => $latest->fetchAll(PDO::FETCH_ASSOC)
        ];
    }

    public function listByCenter(int $centerId): array
    {
        $statement = $this->database->prepare(
            "SELECT c.id_candidature, c.numero_candidature, c.etat_workflow,
                    c.date_creation, ca.id_candidat, ca.nom, ca.prenom, ca.email,
                    ca.telephone, ca.date_naissance, ca.sexe,
                    f.libelle AS filiere, s.libelle AS session,
                    d.date_depot, d.mode_depot
             FROM depots d
             INNER JOIN candidatures c ON c.id_candidature = d.id_candidature
             INNER JOIN candidats ca ON ca.id_candidat = c.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             WHERE d.id_centre = :center
             ORDER BY d.date_depot DESC, c.id_candidature DESC"
        );
        $statement->execute(['center' => $centerId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function showByCenter(int $centerId, int $candidatureId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT c.id_candidature, c.numero_candidature, c.date_creation,
                    c.etat_workflow, ca.nom, ca.prenom, ca.email, ca.telephone,
                    ca.date_naissance, ca.lieu_naissance, ca.sexe,
                    ca.serie_bac, ca.statut_scolaire,
                    f.libelle AS filiere, s.libelle AS session,
                    d.date_depot, d.mode_depot,
                    dc.statut_conformite, dc.delai_regularisation
             FROM depots d
             INNER JOIN candidatures c ON c.id_candidature = d.id_candidature
             INNER JOIN candidats ca ON ca.id_candidat = c.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             LEFT JOIN dossiers_candidature dc ON dc.id_candidature = c.id_candidature
             WHERE d.id_centre = :center
               AND c.id_candidature = :candidature
             LIMIT 1"
        );
        $statement->execute([
            'center' => $centerId,
            'candidature' => $candidatureId
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $pieces = $this->database->prepare(
            "SELECT p.id_piece, p.type, p.statut_validite,
                    p.nom_original, p.date_upload, p.motif_non_conformite
             FROM pieces_justificatives p
             INNER JOIN dossiers_candidature dc ON dc.id_dossier = p.id_dossier
             WHERE dc.id_candidature = :candidature
             ORDER BY p.date_upload DESC, p.id_piece DESC"
        );
        $pieces->execute(['candidature' => $candidatureId]);
        $row['pieces'] = $pieces->fetchAll(PDO::FETCH_ASSOC);
        return $row;
    }

    public function searchCandidates(int $centerId, string $search): array
    {
        $query = trim($search);
        if ($query === '') {
            return [];
        }
        $statement = $this->database->prepare(
            "SELECT DISTINCT ca.id_candidat, ca.nom, ca.prenom, ca.email,
                    ca.telephone, ca.identifiant,
                    c.id_candidature, c.numero_candidature, c.etat_workflow,
                    f.libelle AS filiere, s.libelle AS session,
                    dc.numero_dossier
             FROM depots d
             INNER JOIN candidatures c ON c.id_candidature = d.id_candidature
             INNER JOIN candidats ca ON ca.id_candidat = c.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             LEFT JOIN dossiers_candidature dc ON dc.id_candidature = c.id_candidature
             WHERE d.id_centre = :center
               AND (
                    ca.nom LIKE :search1
                    OR ca.prenom LIKE :search2
                    OR ca.email LIKE :search3
                    OR ca.identifiant LIKE :search4
                    OR c.numero_candidature LIKE :search5
                    OR dc.numero_dossier LIKE :search6
                    OR f.libelle LIKE :search7
                    OR s.libelle LIKE :search8
                    OR c.etat_workflow LIKE :search9
               )
             ORDER BY c.date_creation DESC
             LIMIT 25"
        );
        $like = '%' . $query . '%';
        $statement->execute([
            'center' => $centerId,
            'search1' => $like,
            'search2' => $like,
            'search3' => $like,
            'search4' => $like,
            'search5' => $like,
            'search6' => $like,
            'search7' => $like,
            'search8' => $like,
            'search9' => $like
        ]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

}
