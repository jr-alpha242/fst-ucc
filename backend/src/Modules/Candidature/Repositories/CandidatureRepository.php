<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Repositories;

use PDO;
use Throwable;

final class CandidatureRepository
{
    public function __construct(
        private PDO $connection
    ) {
    }

    /**
     * Retrouve le profil candidat associé au compte connecté.
     */
    public function findCandidateIdByUser(int $userId): ?int
    {
        $sql = "
            SELECT id_candidat
            FROM candidats
            WHERE id_utilisateur = :id_utilisateur
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_utilisateur' => $userId]);

        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * Vérifie l'existence d'une filière.
     */
    public function filiereExists(int $filiereId): bool
    {
        $sql = "
            SELECT COUNT(*)
            FROM filieres
            WHERE id_filiere = :id_filiere
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_filiere' => $filiereId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Récupère l'année académique d'une session.
     */
    public function getSessionAcademicYear(int $sessionId): ?string
    {
        $sql = "
            SELECT annee_academique
            FROM sessions_admission
            WHERE id_session = :id_session
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_session' => $sessionId]);

        $year = $stmt->fetchColumn();

        return $year !== false ? (string) $year : null;
    }

    public function getReferenceData(): array
    {
        $sessions = $this->connection->query(
            "SELECT id_session, libelle, annee_academique,
                    date_debut_depot, date_limite_depot, date_test
             FROM sessions_admission
             WHERE date_debut_depot <= CURRENT_DATE
               AND date_limite_depot >= CURRENT_DATE
             ORDER BY date_limite_depot ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $filieres = $this->connection->query(
            "SELECT id_filiere, code, libelle, description
             FROM filieres
             ORDER BY libelle ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $centres = $this->connection->query(
            "SELECT id_centre, code, libelle, localisation, type_centre
             FROM centres_collecte
             ORDER BY libelle ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        return [
            'sessions' => $sessions,
            'filieres' => $filieres,
            'centres' => $centres
        ];
    }

    public function getSessionDepotWindow(int $sessionId): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT date_debut_depot, date_limite_depot
             FROM sessions_admission
             WHERE id_session = :session_id
             LIMIT 1'
        );
        $statement->execute(['session_id' => $sessionId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Vérifie si le candidat possède déjà une candidature
     * pour cette session.
     */
    public function existsByCandidateAndSession(
        int $candidateId,
        int $sessionId
    ): bool {
        $sql = "
            SELECT COUNT(*)
            FROM candidatures
            WHERE id_candidat = :id_candidat
              AND id_session = :id_session
        ";

        $stmt = $this->connection->prepare($sql);

        $stmt->execute([
            'id_candidat' => $candidateId,
            'id_session' => $sessionId
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Crée une candidature et son dossier dans une transaction.
     */
    public function createWithDossier(
        array $candidatureData,
        array $dossierData
    ): array {
        try {
            $this->connection->beginTransaction();

            $checkSql = "
                SELECT COUNT(*)
                FROM candidats ca
                INNER JOIN sessions_admission s
                    ON s.id_session = :id_session
                INNER JOIN filieres f
                    ON f.id_filiere = :id_filiere
                WHERE ca.id_candidat = :id_candidat
            ";

            $checkStmt = $this->connection->prepare($checkSql);

            $checkStmt->execute([
                'id_session' => $candidatureData['id_session'],
                'id_filiere' => $candidatureData['id_filiere'],
                'id_candidat' => $candidatureData['id_candidat']
            ]);

            if ((int) $checkStmt->fetchColumn() !== 1) {
                throw new \RuntimeException(
                    'Le candidat, la filière ou la session est introuvable.'
                );
            }

            $candidatureSql = "
                INSERT INTO candidatures (
                    numero_candidature,
                    id_candidat,
                    id_filiere,
                    id_session
                ) VALUES (
                    :numero_candidature,
                    :id_candidat,
                    :id_filiere,
                    :id_session
                )
            ";

            $candidatureStmt = $this->connection->prepare($candidatureSql);

            $candidatureStmt->execute([
                'numero_candidature' => $candidatureData['numero_candidature'],
                'id_candidat' => $candidatureData['id_candidat'],
                'id_filiere' => $candidatureData['id_filiere'],
                'id_session' => $candidatureData['id_session']
            ]);

            $candidatureId = (int) $this->connection->lastInsertId();

            $dossierSql = "
                INSERT INTO dossiers_candidature (
                    numero_dossier,
                    id_candidature
                ) VALUES (
                    :numero_dossier,
                    :id_candidature
                )
            ";

            $dossierStmt = $this->connection->prepare($dossierSql);

            $dossierStmt->execute([
                'numero_dossier' => $dossierData['numero_dossier'],
                'id_candidature' => $candidatureId
            ]);

            $dossierId = (int) $this->connection->lastInsertId();

            $this->connection->commit();

            return [
                'id_candidature' => $candidatureId,
                'numero_candidature' => $candidatureData['numero_candidature'],
                'id_dossier' => $dossierId,
                'numero_dossier' => $dossierData['numero_dossier'],
                'id_candidat' => $candidatureData['id_candidat'],
                'id_filiere' => $candidatureData['id_filiere'],
                'id_session' => $candidatureData['id_session']
            ];

        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Vérifie que la candidature appartient au candidat connecté.
     * Verrouille également la ligne pendant la transaction.
     */
    public function findOwnedCandidatureForUpdate(
        int $userId,
        int $candidatureId
    ): ?array {
        $sql = "
            SELECT
                c.id_candidature,
                c.numero_candidature,
                c.id_session,
                c.etat_workflow
            FROM candidatures c
            INNER JOIN candidats ca
                ON ca.id_candidat = c.id_candidat
            WHERE ca.id_utilisateur = :id_utilisateur
              AND c.id_candidature = :id_candidature
            LIMIT 1
            FOR UPDATE
        ";

        $stmt = $this->connection->prepare($sql);

        $stmt->execute([
            'id_utilisateur' => $userId,
            'id_candidature' => $candidatureId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result !== false ? $result : null;
    }

    /**
     * Récupère l'identifiant du dossier associé à une candidature.
     */
    public function findDossierIdByCandidature(
        int $candidatureId
    ): ?int {
        $sql = "
            SELECT id_dossier
            FROM dossiers_candidature
            WHERE id_candidature = :id_candidature
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_candidature' => $candidatureId]);

        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * Vérifie les pièces obligatoires du dossier.
     *
     * Une seule photo d'identité téléversée suffit pour
     * représenter les deux exemplaires physiques demandés.
     *
     * Le diplôme du Bac et la liste d'admission au Bac
     * sont deux pièces alternatives : une seule suffit.
     *
     * Seules les pièces réellement stockées sont comptabilisées.
     * Le statut de validité n'est pas contrôlé à cette étape.
     */
    public function findMissingRequiredPieces(int $dossierId): array
    {
        $sql = "
            SELECT
                type,
                COUNT(*) AS quantite
            FROM pieces_justificatives
            WHERE id_dossier = :id_dossier
              AND chemin_stockage IS NOT NULL
              AND nom_stockage IS NOT NULL
            GROUP BY type
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_dossier' => $dossierId]);

        $quantities = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $quantities[$row['type']] = (int) $row['quantite'];
        }

        $missing = [];

        $requiredPieces = [
            'PHOTO_IDENTITE' => [
                'label' => 'Photos d’identité (deux exemplaires)',
                'quantity' => 1
            ],
            'ATTESTATION_TERMINALE' => [
                'label' => 'Attestation de scolarité de Terminale',
                'quantity' => 1
            ],
            'RELEVE_BAC' => [
                'label' => 'Relevé légalisé des notes du Bac',
                'quantity' => 1
            ],
            'ACTE_NAISSANCE' => [
                'label' => 'Extrait d’acte de naissance',
                'quantity' => 1
            ]
        ];

        foreach ($requiredPieces as $type => $requirement) {
            $received = $quantities[$type] ?? 0;

            if ($received < $requirement['quantity']) {
                $missing[] = [
                    'type' => $type,
                    'libelle' => $requirement['label'],
                    'quantite_requise' => $requirement['quantity'],
                    'quantite_recue' => $received
                ];
            }
        }

        // Le diplôme du Bac OU la liste d'admission au Bac suffit.
        $diplomaCount = $quantities['DIPLOME_BAC'] ?? 0;
        $admissionListCount = $quantities['LISTE_ADMIS_BAC'] ?? 0;

        if ($diplomaCount < 1 && $admissionListCount < 1) {
            $missing[] = [
                'type' => 'DIPLOME_BAC_OU_LISTE_ADMIS_BAC',
                'libelle' => 'Diplôme légalisé du Bac ou liste d’admission au Bac',
                'quantite_requise' => 1,
                'quantite_recue' => 0
            ];
        }

        return $missing;
    }

    /**
     * Vérifie l'existence d'un centre de collecte.
     */
    public function centerExists(int $centerId): bool
    {
        $sql = "
            SELECT COUNT(*)
            FROM centres_collecte
            WHERE id_centre = :id_centre
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_centre' => $centerId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Vérifie si un dépôt existe déjà pour cette candidature.
     */
    public function hasDeposit(int $candidatureId): bool
    {
        $sql = "
            SELECT COUNT(*)
            FROM depots
            WHERE id_candidature = :id_candidature
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_candidature' => $candidatureId]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Enregistre un dépôt effectué en ligne.
     * La transaction est gérée par le service appelant.
     */
    public function createOnlineDeposit(
        int $candidatureId,
        int $centerId
    ): void {
        $sql = "
            INSERT INTO depots (
                date_depot,
                mode_depot,
                id_candidature,
                id_centre
            ) VALUES (
                NOW(),
                'EN_LIGNE',
                :id_candidature,
                :id_centre
            )
        ";

        $stmt = $this->connection->prepare($sql);

        $stmt->execute([
            'id_candidature' => $candidatureId,
            'id_centre' => $centerId
        ]);
    }
}
