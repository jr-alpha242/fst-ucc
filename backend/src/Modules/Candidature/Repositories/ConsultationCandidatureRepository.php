<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Repositories;

use PDO;

final class ConsultationCandidatureRepository
{
    public function __construct(
        private PDO $connection
    ) {
    }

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

    public function findAllByCandidate(int $candidateId): array
    {
        $sql = "
            SELECT
                c.id_candidature,
                c.numero_candidature,
                c.date_creation,
                c.etat_workflow,
                f.libelle AS filiere,
                s.libelle AS session,
                s.annee_academique,
                d.id_dossier,
                d.numero_dossier,
                d.statut_conformite,
                (
                    SELECT COUNT(*)
                    FROM pieces_justificatives p
                    WHERE p.id_dossier = d.id_dossier
                ) AS nombre_pieces
            FROM candidatures c
            INNER JOIN filieres f
                ON f.id_filiere = c.id_filiere
            INNER JOIN sessions_admission s
                ON s.id_session = c.id_session
            LEFT JOIN dossiers_candidature d
                ON d.id_candidature = c.id_candidature
            WHERE c.id_candidat = :id_candidat
            ORDER BY c.date_creation DESC, c.id_candidature DESC
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_candidat' => $candidateId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findOneByCandidate(
        int $candidatureId,
        int $candidateId
    ): ?array {
        $sql = "
            SELECT
                c.id_candidature,
                c.numero_candidature,
                c.date_creation,
                c.etat_workflow,
                f.libelle AS filiere,
                s.libelle AS session,
                s.annee_academique,
                s.date_debut_depot,
                s.date_limite_depot,
                s.date_test,
                d.id_dossier,
                d.numero_dossier,
                d.statut_conformite,
                d.delai_regularisation
            FROM candidatures c
            INNER JOIN filieres f
                ON f.id_filiere = c.id_filiere
            INNER JOIN sessions_admission s
                ON s.id_session = c.id_session
            LEFT JOIN dossiers_candidature d
                ON d.id_candidature = c.id_candidature
            WHERE c.id_candidature = :id_candidature
              AND c.id_candidat = :id_candidat
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute([
            'id_candidature' => $candidatureId,
            'id_candidat' => $candidateId
        ]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    public function findPiecesByDossier(int $dossierId): array
    {
        $sql = "
            SELECT
                id_piece,
                type,
                nom_original,
                nom_stockage,
                chemin_stockage,
                type_mime,
                taille_octets,
                date_upload,
                statut_validite,
                date_verification,
                motif_non_conformite
            FROM pieces_justificatives
            WHERE id_dossier = :id_dossier
            ORDER BY date_upload DESC, id_piece DESC
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['id_dossier' => $dossierId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrouve une pièce uniquement si elle appartient au candidat connecté.
     */
    public function findPieceByCandidateUser(
        int $pieceId,
        int $userId
    ): ?array {
        $sql = "
            SELECT
                p.id_piece,
                p.nom_original,
                p.nom_stockage,
                p.chemin_stockage,
                p.type_mime,
                p.taille_octets
            FROM pieces_justificatives p
            INNER JOIN dossiers_candidature d
                ON d.id_dossier = p.id_dossier
            INNER JOIN candidatures c
                ON c.id_candidature = d.id_candidature
            INNER JOIN candidats ca
                ON ca.id_candidat = c.id_candidat
            WHERE p.id_piece = :id_piece
              AND ca.id_utilisateur = :id_utilisateur
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute([
            'id_piece' => $pieceId,
            'id_utilisateur' => $userId
        ]);

        $piece = $stmt->fetch(PDO::FETCH_ASSOC);

        return $piece ?: null;
    }
}
